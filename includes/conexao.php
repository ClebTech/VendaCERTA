<?php
// Conexão com o banco de dados (MySQL) usando PDO.
// Os dados vêm das variáveis de ambiente do docker-compose.yml;
// se não existirem (ex.: rodando no XAMPP), usa os valores padrão abaixo.

function db(): PDO
{
    static $pdo = null; // a conexão é criada uma vez só e reaproveitada

    if ($pdo === null) {
        $host = getenv('DB_HOST') ?: 'localhost';
        $porta = getenv('DB_PORT') ?: '3306';
        $nome = getenv('DB_NAME') ?: 'vendacerta';
        $usuario = getenv('DB_USER') ?: 'root';
        $senha = getenv('DB_PASS');
        if ($senha === false) {
            $senha = 'root';
        }

        $pdo = new PDO("mysql:host=$host;port=$porta;dbname=$nome;charset=utf8mb4", $usuario, $senha, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,       // erro de SQL vira exceção
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,  // resultados como array ['coluna' => valor]
            PDO::ATTR_EMULATE_PREPARES => false,               // prepared statements de verdade
        ]);
    }

    return $pdo;
}
