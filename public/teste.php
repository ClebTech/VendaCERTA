<?php
// Página de diagnóstico do ambiente (confere PHP e banco). Apagar antes de entregar o projeto.

// Pela internet (túnel da Cloudflare) esta página não abre: ela mostra dados internos.
if (isset($_SERVER['HTTP_CF_CONNECTING_IP'])) {
    http_response_code(404);
    exit('Página não encontrada.');
}

$host = getenv('DB_HOST') ?: 'localhost';
$nome = getenv('DB_NAME') ?: 'vendacerta';
$usuario = getenv('DB_USER') ?: 'root';
$senha = getenv('DB_PASS') !== false ? getenv('DB_PASS') : 'root';

$conectou = false;
$tabelas = [];
$usuarios = [];
$erro = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$nome;charset=utf8mb4", $usuario, $senha, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    $tabelas = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $usuarios = in_array('usuario', $tabelas, true)
        ? $pdo->query('SELECT email, perfil, status, LEFT(senha, 7) AS inicio_senha FROM usuario ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)
        : [];
    $conectou = true;
} catch (PDOException $e) {
    $erro = $e->getMessage();
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>VendaCerta — teste do ambiente</title>
    <style>
        body { margin: 0; font-family: system-ui, sans-serif; background: #F0F9FF; color: #0F172A; }
        main { max-width: 560px; margin: 60px auto; background: #FFFFFF; border: 1px solid #DCE8F2; border-radius: 12px; padding: 32px; }
        h1 { margin: 0 0 4px; font-size: 22px; }
        p { color: #475569; }
        .ok { background: #D1FAE5; color: #047857; padding: 10px 14px; border-radius: 8px; }
        .erro { background: #FEE2E2; color: #B91C1C; padding: 10px 14px; border-radius: 8px; }
        li { padding: 2px 0; }
    </style>
</head>
<body>
<main>
    <h1>VendaCerta — ambiente</h1>
    <p>PHP <?= htmlspecialchars(PHP_VERSION) ?> rodando · <?= date('d/m/Y H:i') ?></p>

    <?php if ($conectou): ?>
        <div class="ok">Conectado ao banco “<?= htmlspecialchars($nome) ?>” com sucesso.</div>
        <p>Tabelas encontradas (<?= count($tabelas) ?>):</p>
        <ul>
            <?php foreach ($tabelas as $tabela): ?>
                <li><?= htmlspecialchars($tabela) ?></li>
            <?php endforeach; ?>
        </ul>
        <p>Usuários cadastrados (<?= count($usuarios) ?>):</p>
        <ul>
            <?php foreach ($usuarios as $u): ?>
                <li><?= htmlspecialchars($u['email']) ?> · <?= htmlspecialchars($u['perfil']) ?> · <?= $u['status'] ? 'ativo' : 'inativo' ?> · senha começa com <?= htmlspecialchars($u['inicio_senha']) ?></li>
            <?php endforeach; ?>
        </ul>
    <?php else: ?>
        <div class="erro">Não foi possível conectar ao banco: <?= htmlspecialchars($erro) ?></div>
        <p>Confira se o container do MySQL está rodando (<code>docker compose ps</code>).</p>
    <?php endif; ?>
    <p><a href="index.php">Ir para o login →</a></p>
</main>
</body>
</html>
