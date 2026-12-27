<?php

/**
 * Regras das ordens de serviço.
 *
 * O caminho normal: recebida -> em análise -> aguardando aprovação
 * (com orçamento) -> em reparo -> pronta -> entregue com garantia.
 * Cancelar pode de qualquer etapa antes da entrega, sempre com motivo:
 * cliente que não aprova o orçamento não pode virar "sumiu da lista".
 */
class Ordens
{
    public const STATUS = [
        'recebida'             => 'Recebida',
        'em_analise'           => 'Em análise',
        'aguardando_aprovacao' => 'Aguardando aprovação',
        'em_reparo'            => 'Em reparo',
        'pronta'               => 'Pronta p/ retirada',
        'entregue'             => 'Entregue',
        'cancelada'            => 'Cancelada',
    ];

    // Prazo de parada por etapa, em dias: ordem aberta sem mudar de
    // status além do prazo da etapa atual entra no alerta de parada.
    // O tempo conta desde a última troca registrada no histórico, não
    // desde a entrada do aparelho. Cada etapa tem seu ritmo: aguardando
    // aprovação depende do cliente e pode esperar mais; reparo parado
    // é a loja que travou, então alerta antes. Ajuste aqui se a
    // assistência trabalhar com outros prazos.
    public const DIAS_PARADA_POR_STATUS = [
        'recebida'             => 1,
        'em_analise'           => 2,
        'aguardando_aprovacao' => 5,
        'em_reparo'            => 3,
        'pronta'               => 7,
    ];

    private const TRANSICOES = [
        'recebida'             => ['em_analise', 'cancelada'],
        'em_analise'           => ['aguardando_aprovacao', 'cancelada'],
        'aguardando_aprovacao' => ['em_reparo', 'cancelada'],
        'em_reparo'            => ['pronta', 'cancelada'],
        'pronta'               => ['entregue', 'cancelada'],
        'entregue'             => [],
        'cancelada'            => [],
    ];

    public function __construct(private PDO $pdo)
    {
    }

    public function ordem(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM ordens WHERE id = ?');
        $stmt->execute([$id]);
        $ordem = $stmt->fetch();
        return $ordem ?: null;
    }

    public function historico(int $ordemId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM ordem_historico WHERE ordem_id = ? ORDER BY id'
        );
        $stmt->execute([$ordemId]);
        return $stmt->fetchAll();
    }

    /** Lista com filtro de status e busca (cliente, equipamento, telefone). */
    public function ordens(?string $status, string $busca, bool $soAtrasadas = false, bool $soParadas = false): array
    {
        $where = [];
        $params = [];
        if ($status !== null && isset(self::STATUS[$status])) {
            $where[] = 'o.status = ?';
            $params[] = $status;
        }
        if ($soAtrasadas) {
            // Atrasada: previsão passou e o equipamento ainda está na loja.
            $where[] = "o.previsao IS NOT NULL AND o.previsao < CURDATE()
                        AND o.status NOT IN ('entregue', 'cancelada')";
        }
        if ($soParadas) {
            $where[] = self::condicaoParadaSql();
        }
        if ($busca !== '') {
            $termo = '%' . escaparLike($busca) . '%';
            $where[] = '(o.cliente LIKE ? OR o.equipamento LIKE ? OR o.telefone LIKE ?)';
            array_push($params, $termo, $termo, $termo);
        }

        // ultima_mudanca vem do histórico: é quando o status atual começou.
        // Sem histórico (dado antigo), cai para a data de criação da ordem.
        $sql = 'SELECT o.*, COALESCE(h.ultima_mudanca, o.criado_em) AS ultima_mudanca,
                       DATEDIFF(CURDATE(), DATE(COALESCE(h.ultima_mudanca, o.criado_em))) AS dias_parada
                  FROM ordens o
                  LEFT JOIN (SELECT ordem_id, MAX(criado_em) AS ultima_mudanca
                               FROM ordem_historico GROUP BY ordem_id) h
                    ON h.ordem_id = o.id'
             . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
             . " ORDER BY FIELD(o.status, 'recebida', 'em_analise',
                        'aguardando_aprovacao', 'em_reparo', 'pronta',
                        'entregue', 'cancelada'),
                          o.previsao IS NULL, o.previsao, o.id DESC
                 LIMIT 200";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Contadores para a tela inicial. */
    public function resumo(): array
    {
        $linhas = $this->pdo->query(
            'SELECT status, COUNT(*) AS qtd FROM ordens GROUP BY status'
        )->fetchAll();
        $resumo = array_fill_keys(array_keys(self::STATUS), 0);
        foreach ($linhas as $linha) {
            $resumo[$linha['status']] = (int) $linha['qtd'];
        }
        $resumo['atrasadas'] = (int) $this->pdo->query(
            "SELECT COUNT(*) FROM ordens
              WHERE previsao IS NOT NULL AND previsao < CURDATE()
                AND status NOT IN ('entregue', 'cancelada')"
        )->fetchColumn();
        $resumo['paradas'] = (int) $this->pdo->query(
            "SELECT COUNT(*) FROM ordens o
              LEFT JOIN (SELECT ordem_id, MAX(criado_em) AS ultima_mudanca
                           FROM ordem_historico GROUP BY ordem_id) h
                ON h.ordem_id = o.id
              WHERE " . self::condicaoParadaSql()
        )->fetchColumn();
        return $resumo;
    }

    /** Prazo de parada da etapa, em dias; null para etapa encerrada. */
    public static function prazoParada(string $status): ?int
    {
        return self::DIAS_PARADA_POR_STATUS[$status] ?? null;
    }

    /** Ordem aberta parada há dias demais na etapa atual? */
    public static function parada(array $ordem): bool
    {
        $prazo = self::prazoParada((string) ($ordem['status'] ?? ''));
        return $prazo !== null
            && (int) ($ordem['dias_parada'] ?? 0) >= $prazo;
    }

    /**
     * Condição SQL do alerta de parada, com o prazo de cada etapa.
     * Os valores vêm só da constante acima (inteiros do próprio código,
     * nunca de entrada do usuário), por isso entram direto no SQL.
     * Espera os aliases o (ordens) e h (última mudança do histórico).
     */
    private static function condicaoParadaSql(): string
    {
        $casos = '';
        foreach (self::DIAS_PARADA_POR_STATUS as $status => $dias) {
            $casos .= " WHEN '" . $status . "' THEN " . (int) $dias;
        }
        return "o.status IN ('" . implode("', '", array_keys(self::DIAS_PARADA_POR_STATUS)) . "')
                AND DATEDIFF(CURDATE(), DATE(COALESCE(h.ultima_mudanca, o.criado_em)))
                    >= CASE o.status" . $casos . ' END';
    }

    public function criar(array $dados, ?string $usuario = null): int
    {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO ordens
                    (cliente, telefone, equipamento, defeito, previsao,
                     garantia_dias, observacao)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $dados['cliente'], $dados['telefone'] ?: null,
                $dados['equipamento'], $dados['defeito'],
                $dados['previsao'], $dados['garantia_dias'],
                $dados['observacao'] ?: null,
            ]);
            $id = (int) $this->pdo->lastInsertId();
            $this->registrar($id, null, 'recebida', 'Equipamento recebido na loja', $usuario);
            $this->pdo->commit();
            return $id;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Edita dados, diagnóstico e valores. Depois de pronta, só o valor
     * final ainda pode mudar (desconto na retirada, por exemplo);
     * entregue ou cancelada não edita mais.
     */
    public function editar(int $id, array $dados): ?string
    {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('SELECT status FROM ordens WHERE id = ? FOR UPDATE');
            $stmt->execute([$id]);
            $status = $stmt->fetchColumn();
            if ($status === false) {
                $this->pdo->rollBack();
                return 'Ordem não encontrada.';
            }
            if (in_array($status, ['entregue', 'cancelada'], true)) {
                $this->pdo->rollBack();
                return 'Ordem ' . mb_strtolower(self::STATUS[$status]) . ' não pode ser editada.';
            }
            if ($status === 'pronta') {
                $stmt = $this->pdo->prepare(
                    'UPDATE ordens SET valor_final = ? WHERE id = ?'
                );
                $stmt->execute([$dados['valor_final'], $id]);
            } else {
                $stmt = $this->pdo->prepare(
                    'UPDATE ordens
                        SET cliente = ?, telefone = ?, equipamento = ?,
                            defeito = ?, diagnostico = ?, orcamento = ?,
                            valor_final = ?, previsao = ?, garantia_dias = ?,
                            observacao = ?
                      WHERE id = ?'
                );
                $stmt->execute([
                    $dados['cliente'], $dados['telefone'] ?: null,
                    $dados['equipamento'], $dados['defeito'],
                    $dados['diagnostico'] ?: null, $dados['orcamento'],
                    $dados['valor_final'], $dados['previsao'],
                    $dados['garantia_dias'], $dados['observacao'] ?: null, $id,
                ]);
            }
            $this->pdo->commit();
            return null;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Muda o status respeitando o fluxo. Erro em texto, ou null se deu certo. */
    public function mudarStatus(int $id, string $novo, ?string $motivo, ?string $usuario = null): ?string
    {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('SELECT * FROM ordens WHERE id = ? FOR UPDATE');
            $stmt->execute([$id]);
            $ordem = $stmt->fetch();
            if (!$ordem) {
                $this->pdo->rollBack();
                return 'Ordem não encontrada.';
            }

            $atual = $ordem['status'];
            if (!in_array($novo, self::TRANSICOES[$atual] ?? [], true)) {
                $this->pdo->rollBack();
                return 'Ordem ' . mb_strtolower(self::STATUS[$atual])
                     . ' não pode virar ' . mb_strtolower(self::STATUS[$novo] ?? $novo) . '.';
            }
            // Sem orçamento não tem o que o cliente aprovar.
            if ($novo === 'aguardando_aprovacao'
                && ($ordem['orcamento'] === null || (float) $ordem['orcamento'] <= 0)) {
                $this->pdo->rollBack();
                return 'Informe o valor do orçamento antes de pedir a aprovação do cliente.';
            }
            if ($novo === 'cancelada' && trim((string) $motivo) === '') {
                $this->pdo->rollBack();
                return 'Informe o motivo do cancelamento (ex.: cliente não aprovou o orçamento).';
            }

            $stmt = $this->pdo->prepare(
                'UPDATE ordens
                    SET status = ?,
                        entregue_em = IF(? = \'entregue\', NOW(), entregue_em),
                        valor_final = IF(? = \'pronta\' AND valor_final IS NULL,
                                         orcamento, valor_final),
                        motivo_cancelamento = IF(? = \'cancelada\', ?, motivo_cancelamento)
                  WHERE id = ?'
            );
            $stmt->execute([$novo, $novo, $novo, $novo, $motivo, $id]);

            $detalhe = match ($novo) {
                'em_analise' => 'Aberto para diagnóstico',
                'aguardando_aprovacao' => 'Orçamento de ' . reais((float) $ordem['orcamento'])
                    . ' aguardando aprovação do cliente',
                'em_reparo' => 'Cliente aprovou o orçamento',
                'pronta' => 'Reparo concluído, aguardando retirada',
                'entregue' => 'Entregue ao cliente, garantia de '
                    . (int) $ordem['garantia_dias'] . ' dias',
                'cancelada' => 'Cancelada: ' . trim((string) $motivo),
                default => self::STATUS[$novo],
            };
            $this->registrar($id, $atual, $novo, $detalhe, $usuario);
            $this->pdo->commit();
            return null;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Data em que a garantia acaba, para ordem já entregue. */
    public static function garantiaAte(array $ordem): ?string
    {
        if (!$ordem['entregue_em']) {
            return null;
        }
        $d = new DateTime($ordem['entregue_em']);
        $d->modify('+' . (int) $ordem['garantia_dias'] . ' days');
        return $d->format('Y-m-d');
    }

    /**
     * Grava a troca no histórico com data/hora e quem fez. Se o cliente
     * reclamar da demora, dá para mostrar quanto tempo a ordem ficou em
     * cada etapa e quem mexeu nela — numa assistência com mais de uma
     * pessoa no balcão, isso resolve a dúvida na hora.
     */
    private function registrar(int $ordemId, ?string $de, string $para,
                               ?string $detalhe, ?string $usuario): void
    {
        $usuario = trim((string) $usuario);
        $stmt = $this->pdo->prepare(
            'INSERT INTO ordem_historico
                (ordem_id, status_anterior, status_novo, detalhe, usuario)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$ordemId, $de, $para,
            $detalhe !== null ? mb_substr($detalhe, 0, 255) : null,
            $usuario !== '' ? mb_substr($usuario, 0, 80) : null]);
    }
}
