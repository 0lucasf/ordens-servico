-- Garante UTF-8 na importação mesmo se o cliente MySQL/MariaDB
-- estiver com charset padrão latin1 (senão os acentos dos
-- exemplos entram duplicados: "Pão" vira "PÃ£o").
SET NAMES utf8mb4;

-- Ordens de serviço — banco MySQL/MariaDB
-- Importe com: mysql -u root -p ordens_servico < database.sql
-- Pode importar de novo sem duplicar os exemplos.
-- Banco já existente, de antes do histórico guardar o usuário? Rode uma vez:
-- ALTER TABLE ordem_historico ADD COLUMN usuario VARCHAR(80) NULL AFTER detalhe;

CREATE TABLE IF NOT EXISTS usuarios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(80) NOT NULL,
    email VARCHAR(120) NOT NULL UNIQUE,
    senha VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Ordem de serviço de assistência técnica / oficina pequena.
-- O equipamento entra, passa por análise e orçamento, o cliente aprova,
-- conserta, fica pronto e é entregue com garantia.
CREATE TABLE IF NOT EXISTS ordens (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cliente VARCHAR(80) NOT NULL,
    telefone VARCHAR(20) NULL,
    equipamento VARCHAR(120) NOT NULL,
    defeito VARCHAR(255) NOT NULL,
    diagnostico VARCHAR(255) NULL,
    orcamento DECIMAL(10,2) NULL,
    valor_final DECIMAL(10,2) NULL,
    status ENUM('recebida','em_analise','aguardando_aprovacao','em_reparo',
                'pronta','entregue','cancelada')
        NOT NULL DEFAULT 'recebida',
    previsao DATE NULL,
    garantia_dias INT UNSIGNED NOT NULL DEFAULT 90,
    observacao VARCHAR(255) NULL,
    motivo_cancelamento VARCHAR(255) NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    entregue_em DATETIME NULL,
    CONSTRAINT ck_ordem_orcamento CHECK (orcamento IS NULL OR orcamento >= 0),
    CONSTRAINT ck_ordem_valor_final CHECK (valor_final IS NULL OR valor_final >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ordem_historico (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ordem_id INT UNSIGNED NOT NULL,
    status_anterior VARCHAR(30) NULL,
    status_novo VARCHAR(30) NOT NULL,
    detalhe VARCHAR(255) NULL,
    -- Quem fez a troca de status (nome do usuário logado). Nulo nos
    -- registros antigos, de antes desta coluna existir.
    usuario VARCHAR(80) NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_historico_ordem FOREIGN KEY (ordem_id)
        REFERENCES ordens (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Usuário de teste: dono@exemplo.com / os123456 (troque em uso real)
INSERT IGNORE INTO usuarios (id, nome, email, senha) VALUES
(1, 'Dono da assistência', 'dono@exemplo.com',
 '$2y$10$j912x9lvm2mSkBaXxOyQIO8LezLaVuoUibS.FH6wuTFFmNTnu/r.K');

-- Exemplos em cada etapa, com datas relativas à importação.
INSERT IGNORE INTO ordens
(id, cliente, telefone, equipamento, defeito, diagnostico, orcamento,
 valor_final, status, previsao, garantia_dias, observacao, criado_em, entregue_em) VALUES
(1, 'Dona Fátima Ribeiro', '87 98111-3344', 'Celular Samsung A14',
 'Tela quebrada, mas o aparelho liga', NULL, NULL, NULL,
 'recebida', CURDATE() + INTERVAL 3 DAY, 90, 'Cliente trouxe sem carregador',
 NOW() - INTERVAL 2 HOUR, NULL),
(2, 'Seu Jorge Mendes', '87 98222-5566', 'Notebook Positivo',
 'Não liga, só acende a luz do carregador', 'Fonte interna queimada', 280.00, NULL,
 'aguardando_aprovacao', CURDATE() + INTERVAL 4 DAY, 90,
 'Cliente pediu para avisar antes de trocar peça', NOW() - INTERVAL 1 DAY, NULL),
(3, 'Padaria Pão Dourado', '87 3761-0000', 'Impressora Epson L3250',
 'Puxa duas folhas de uma vez', 'Rolete de alimentação gasto', 150.00, NULL,
 'em_reparo', CURDATE() + INTERVAL 1 DAY, 90, NULL, NOW() - INTERVAL 2 DAY, NULL),
(4, 'Carlos Eduardo Silva', '87 98333-7788', 'Celular Motorola G22',
 'Bateria descarrega em poucas horas', 'Bateria viciada, trocada por uma nova',
 190.00, 190.00, 'pronta', CURDATE(), 90, 'Avisado no WhatsApp',
 NOW() - INTERVAL 3 DAY, NULL),
(5, 'Dona Cleide Santos', '87 98444-9900', 'Ventilador Arno 40cm',
 'Faz barulho e gira fraco', 'Capacitor trocado e eixo lubrificado',
 80.00, 75.00, 'entregue', CURDATE() - INTERVAL 5 DAY, 90, NULL,
 NOW() - INTERVAL 7 DAY, NOW() - INTERVAL 5 DAY),
(6, 'Restaurante Sabor da Terra', '87 98555-1122', 'Freezer horizontal',
 'Não gela direito, junta gelo na tampa', 'Borracha da tampa ressecada',
 320.00, NULL, 'em_analise', CURDATE() - INTERVAL 1 DAY, 90,
 'Urgente: tem mercadoria dentro', NOW() - INTERVAL 4 DAY, NULL);

INSERT IGNORE INTO ordem_historico (id, ordem_id, status_anterior, status_novo, detalhe, usuario, criado_em) VALUES
(1, 1, NULL, 'recebida', 'Equipamento recebido na loja', 'Dono da assistência', NOW() - INTERVAL 2 HOUR),
(2, 2, NULL, 'recebida', 'Equipamento recebido na loja', 'Dono da assistência', NOW() - INTERVAL 1 DAY),
(3, 2, 'recebida', 'em_analise', 'Aberto para diagnóstico', 'Dono da assistência', NOW() - INTERVAL 20 HOUR),
(4, 2, 'em_analise', 'aguardando_aprovacao', 'Orçamento de R$ 280,00 aguardando aprovação do cliente', 'Dono da assistência', NOW() - INTERVAL 18 HOUR),
(5, 3, NULL, 'recebida', 'Equipamento recebido na loja', 'Dono da assistência', NOW() - INTERVAL 2 DAY),
(6, 3, 'recebida', 'em_analise', 'Aberto para diagnóstico', 'Dono da assistência', NOW() - INTERVAL 2 DAY),
(7, 3, 'em_analise', 'aguardando_aprovacao', 'Orçamento de R$ 150,00 aguardando aprovação do cliente', 'Dono da assistência', NOW() - INTERVAL 1 DAY),
(8, 3, 'aguardando_aprovacao', 'em_reparo', 'Cliente aprovou o orçamento', 'Dono da assistência', NOW() - INTERVAL 1 DAY),
(9, 4, NULL, 'recebida', 'Equipamento recebido na loja', 'Dono da assistência', NOW() - INTERVAL 3 DAY),
(10, 4, 'recebida', 'em_analise', 'Aberto para diagnóstico', 'Dono da assistência', NOW() - INTERVAL 3 DAY),
(11, 4, 'em_analise', 'aguardando_aprovacao', 'Orçamento de R$ 190,00 aguardando aprovação do cliente', 'Dono da assistência', NOW() - INTERVAL 2 DAY),
(12, 4, 'aguardando_aprovacao', 'em_reparo', 'Cliente aprovou o orçamento', 'Dono da assistência', NOW() - INTERVAL 2 DAY),
(13, 4, 'em_reparo', 'pronta', 'Reparo concluído, aguardando retirada', 'Dono da assistência', NOW() - INTERVAL 5 HOUR),
(14, 5, NULL, 'recebida', 'Equipamento recebido na loja', 'Dono da assistência', NOW() - INTERVAL 7 DAY),
(15, 5, 'recebida', 'em_analise', 'Aberto para diagnóstico', 'Dono da assistência', NOW() - INTERVAL 7 DAY),
(16, 5, 'em_analise', 'aguardando_aprovacao', 'Orçamento de R$ 80,00 aguardando aprovação do cliente', 'Dono da assistência', NOW() - INTERVAL 6 DAY),
(17, 5, 'aguardando_aprovacao', 'em_reparo', 'Cliente aprovou o orçamento', 'Dono da assistência', NOW() - INTERVAL 6 DAY),
(18, 5, 'em_reparo', 'pronta', 'Reparo concluído, aguardando retirada', 'Dono da assistência', NOW() - INTERVAL 5 DAY),
(19, 5, 'pronta', 'entregue', 'Entregue ao cliente, garantia de 90 dias', 'Dono da assistência', NOW() - INTERVAL 5 DAY),
(20, 6, NULL, 'recebida', 'Equipamento recebido na loja', 'Dono da assistência', NOW() - INTERVAL 4 DAY),
(21, 6, 'recebida', 'em_analise', 'Aberto para diagnóstico', 'Dono da assistência', NOW() - INTERVAL 3 DAY);
