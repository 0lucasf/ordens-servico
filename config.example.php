<?php
// Copie para config.php e ajuste os dados do MySQL.
// O config.php não vai para o Git (está no .gitignore).
return [
    'host'    => '127.0.0.1',
    'banco'   => 'ordens_servico',
    'usuario' => 'root',
    'senha'   => '',
    // Credencial de demonstração e senha de banco padrão só são
    // aceitas em localhost. Para uma demonstração pública
    // consciente, mude para true; em uso real, troque as senhas.
    'permitir_credencial_demo' => false,
];
