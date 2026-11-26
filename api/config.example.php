<?php
// Copie este arquivo para config.php e ajuste os valores.
// O config.php não deve ser enviado ao GitHub (já está no .gitignore).
return [
    'db_host'  => 'localhost',
    'db_port'  => 3306,
    'db_name'  => 'mineralux',
    'db_user'  => 'root',
    'db_pass'  => '',          // no XAMPP e no WAMP o padrão é senha vazia
    'timezone' => 'America/Sao_Paulo',
    'debug'    => false,       // true mostra o detalhe dos erros internos (só em desenvolvimento)
];
