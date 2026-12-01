<?php
// Topo comum das páginas internas: <head>, menu lateral e abertura do conteúdo.
// Antes de incluir, a página define:
//   $titulo     → texto da aba do navegador (ex.: 'Vendas')
//   $menuAtivo  → item do menu destacado (ex.: 'vendas')

$titulo = $titulo ?? 'VendaCerta';
$menuAtivo = $menuAtivo ?? '';

// Dados de quem está logado (a página já chamou exigir_login() antes de incluir este arquivo)
$usuarioLogado = usuario_logado();
$nomeLoja = $_SESSION['empresa']['razao_social'] ?? 'Administração';

// Cor principal escolhida pela loja em Configurações › Aparência (só aceita #RRGGBB)
$corLoja = $_SESSION['empresa']['cor_primaria'] ?? '';
$corLoja = preg_match('/^#[0-9A-Fa-f]{6}$/', $corLoja) ? $corLoja : '';
$corSecundaria = $_SESSION['empresa']['cor_secundaria'] ?? '';
$corSecundaria = preg_match('/^#[0-9A-Fa-f]{6}$/', $corSecundaria) ? $corSecundaria : '';
$logoLoja = $_SESSION['empresa']['logo_url'] ?? '';

$nomesPerfil = [
    'admin_plataforma' => 'Admin. da plataforma',
    'administrador' => 'Administrador',
    'vendedor' => 'Vendedor',
];

// Itens do menu: [chave, texto, arquivo, perfis que podem ver]
$itensMenu = [
    ['dashboard', 'Dashboard', 'dashboard.php', ['administrador', 'vendedor']],
    ['vendas', 'Vendas', 'vendas.php', ['administrador', 'vendedor']],
    ['metas', 'Metas', 'metas.php', ['administrador', 'vendedor']],
    ['vendedores', 'Vendedores', 'vendedores.php', ['administrador']],
    ['produtos', 'Produtos', 'produtos.php', ['administrador']],
    ['clientes', 'Clientes', 'clientes.php', ['administrador', 'vendedor']],
    ['relatorios', 'Relatórios', 'relatorios.php', ['administrador']],
    ['configuracoes', 'Configurações', 'configuracoes.php', ['administrador']],
    ['empresas', 'Empresas', 'empresas.php', ['admin_plataforma']],
];
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($titulo) ?> · VendaCerta</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/style.css?v=<?= filemtime(__DIR__ . '/../public/css/style.css') ?>">
    <?php if ($corLoja || $corSecundaria): ?>
        <style>:root {
            <?= $corLoja ? '--cor-primaria: ' . $corLoja . ';' : '' ?>
            <?= $corSecundaria ? '--cor-secundaria: ' . $corSecundaria . ';' : '' ?>
        }</style>
    <?php endif; ?>
</head>
<body>
<div class="app">
    <nav class="menu-lateral" aria-label="Menu principal">
        <a href="<?= e(pagina_inicial($usuarioLogado['perfil'])) ?>" class="logo">
            <?php if ($logoLoja): ?>
                <img src="<?= e($logoLoja) ?>" alt="" class="logo-imagem">
            <?php else: ?>
                <span class="logo-icone"><?= icone('logo', 18) ?></span>
            <?php endif; ?>
            <span class="logo-texto"><span class="logo-nome">Venda<span>CERTA</span></span><small><?= e($nomeLoja) ?></small></span>
        </a>

        <div class="menu-itens">
            <?php foreach ($itensMenu as [$chave, $texto, $arquivo, $perfis]): ?>
                <?php if (in_array($usuarioLogado['perfil'], $perfis, true)): ?>
                    <a href="<?= e($arquivo) ?>" class="menu-item<?= $chave === $menuAtivo ? ' ativo' : '' ?>"
                        <?= $chave === $menuAtivo ? 'aria-current="page"' : '' ?>>
                        <?= icone($chave) ?><?= e($texto) ?>
                    </a>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>

        <div class="menu-usuario">
            <span class="avatar" aria-hidden="true"><?= e(iniciais($usuarioLogado['nome'])) ?></span>
            <span class="menu-usuario-dados">
                <strong><?= e($usuarioLogado['nome']) ?></strong>
                <small><?= e($nomesPerfil[$usuarioLogado['perfil']] ?? '') ?></small>
            </span>
            <a href="sair.php" class="botao-icone" aria-label="Sair"><?= icone('sair') ?></a>
        </div>
    </nav>

    <main class="conteudo">
        <?php mostrar_flash(); ?>
