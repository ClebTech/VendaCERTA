<?php
// Tela de login (UC01 - Realizar login)

require __DIR__ . '/../includes/inicio.php';

// Já está logado? Vai direto para a página inicial do perfil
if ($usuario = usuario_logado()) {
    redirecionar(pagina_inicial($usuario['perfil']));
}

$email = '';
$erro = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();

    $email = mb_strtolower(trim($_POST['email'] ?? ''));
    $senha = $_POST['senha'] ?? '';

    if ($email === '' || $senha === '') {
        $erro = 'Preencha o e-mail e a senha.';
    } else {
        $erro = fazer_login($email, $senha);
    }

    if ($erro === null) {
        redirecionar(pagina_inicial($_SESSION['usuario']['perfil']));
    }
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Entrar · VendaCerta</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/style.css?v=<?= filemtime(__DIR__ . '/css/style.css') ?>">
</head>
<body>
<main class="pagina-login">
    <form method="post" class="cartao cartao-login formulario" novalidate>
        <?= campo_csrf() ?>

        <div class="logo">
            <span class="logo-icone"><?= icone('logo', 20) ?></span>
            <span class="logo-texto"><span class="logo-nome">Venda<span>CERTA</span></span><small>SYSTEMS</small></span>
        </div>
        <p>Gestão comercial para lojas de roupa</p>

        <?php mostrar_flash(); ?>
        <?php if ($erro): ?>
            <div class="alerta alerta-erro" role="alert"><?= e($erro) ?></div>
        <?php endif; ?>

        <label class="campo">E-mail
            <input type="email" name="email" value="<?= e($email) ?>" placeholder="exemplo@sualoja.com.br"
                   autocomplete="username" required autofocus>
        </label>
        <label class="campo">Senha
            <input type="password" name="senha" placeholder="••••••••" autocomplete="current-password" required>
        </label>

        <button type="submit" class="botao">Entrar</button>
    </form>
</main>
</body>
</html>
