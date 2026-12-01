<?php
// Configurações da loja (UC11 - Gerenciar configurações). Só o administrador da loja acessa.
// Três abas: Perfil da loja, Usuários e permissões, Aparência (logo e cores).

require __DIR__ . '/../includes/inicio.php';
$eu = exigir_login(['administrador']);
$lojaId = empresa_id();

$abas = ['perfil' => 'Perfil da loja', 'usuarios' => 'Usuários e permissões', 'aparencia' => 'Aparência'];
$descricoes = [
    'perfil' => 'Nome, endereço e contato',
    'usuarios' => 'Acessos dos administradores e vendedores',
    'aparencia' => 'Logomarca e cores do sistema',
];
$aba = $_GET['aba'] ?? 'perfil';
if (!isset($abas[$aba])) {
    $aba = 'perfil';
}

$erros = [];

$sql = db()->prepare('SELECT * FROM empresa WHERE id = ?');
$sql->execute([$lojaId]);
$loja = $sql->fetch();

// Dados do formulário de usuário (aba Usuários)
$editandoUsuario = (int) ($_GET['editar'] ?? 0);
$usuarioForm = ['nome' => '', 'email' => '', 'perfil' => 'vendedor', 'status' => 1];

/** Mantém o menu lateral e o topo com os dados novos da loja. */
function atualizar_loja_na_sessao(array $loja): void
{
    $_SESSION['empresa'] = [
        'razao_social' => $loja['razao_social'],
        'cor_primaria' => $loja['cor_primaria'],
        'cor_secundaria' => $loja['cor_secundaria'],
        'logo_url' => $loja['logo_url'],
    ];
}


// ===================== Ações =====================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();
    $acao = $_POST['acao'] ?? '';

    // ---------- Aba Perfil ----------
    if ($acao === 'perfil') {
        $aba = 'perfil';
        $loja['razao_social'] = trim($_POST['razao_social'] ?? '');
        $loja['telefone'] = trim($_POST['telefone'] ?? '');
        $loja['email'] = mb_strtolower(trim($_POST['email'] ?? ''));
        $loja['endereco'] = trim($_POST['endereco'] ?? '');

        if ($loja['razao_social'] === '') {
            $erros['razao_social'] = 'Informe a razão social.';
        }
        if ($loja['email'] !== '' && !email_valido($loja['email'])) {
            $erros['email'] = 'E-mail inválido.';
        }
        if (!$erros) {
            $sql = db()->prepare('UPDATE empresa SET razao_social = ?, telefone = ?, email = ?, endereco = ? WHERE id = ?');
            $sql->execute([$loja['razao_social'], $loja['telefone'], $loja['email'], $loja['endereco'], $lojaId]);
            atualizar_loja_na_sessao($loja);
            flash('sucesso', 'Dados da loja atualizados.');
            redirecionar('configuracoes.php?aba=perfil');
        }
    }

    // ---------- Aba Usuários: salvar ----------
    if ($acao === 'usuario') {
        $aba = 'usuarios';
        $id = (int) ($_POST['id'] ?? 0);
        $usuarioForm = [
            'nome' => trim($_POST['nome'] ?? ''),
            'email' => mb_strtolower(trim($_POST['email'] ?? '')),
            'perfil' => $_POST['perfil'] ?? '',
            'status' => isset($_POST['status']) ? 1 : 0,
        ];
        $senha = $_POST['senha'] ?? '';

        // Se for edição, confere que o usuário é desta loja
        if ($id) {
            $sql = db()->prepare('SELECT id FROM usuario WHERE id = ? AND empresa_id = ?');
            $sql->execute([$id, $lojaId]);
            if (!$sql->fetch()) {
                flash('erro', 'Usuário não encontrado.');
                redirecionar('configuracoes.php?aba=usuarios');
            }
        }

        if ($usuarioForm['nome'] === '') {
            $erros['nome'] = 'Informe o nome.';
        }
        if (!email_valido($usuarioForm['email'])) {
            $erros['email'] = 'E-mail inválido.';
        } else {
            $sql = db()->prepare('SELECT COUNT(*) FROM usuario WHERE email = ? AND id <> ?');
            $sql->execute([$usuarioForm['email'], $id]);
            if ($sql->fetchColumn() > 0) {
                $erros['email'] = 'Este e-mail já é usado por outro usuário.';
            }
        }
        if (!in_array($usuarioForm['perfil'], ['administrador', 'vendedor'], true)) {
            $erros['perfil'] = 'Escolha o perfil.';
        }
        if ((!$id || $senha !== '') && mb_strlen($senha) < 6) {
            $erros['senha'] = 'A senha precisa ter pelo menos 6 caracteres.';
        }
        // Proteção: o administrador não pode tirar o próprio acesso
        if ($id === $eu['id'] && ($usuarioForm['perfil'] !== 'administrador' || !$usuarioForm['status'])) {
            $erros['perfil'] = 'Você não pode mudar o seu próprio perfil nem se inativar.';
        }

        if (!$erros) {
            db()->beginTransaction();
            if ($id) {
                $sql = db()->prepare('UPDATE usuario SET nome = ?, email = ?, perfil = ?, status = ? WHERE id = ?');
                $sql->execute([$usuarioForm['nome'], $usuarioForm['email'], $usuarioForm['perfil'], $usuarioForm['status'], $id]);
                if ($senha !== '') {
                    $sql = db()->prepare('UPDATE usuario SET senha = ? WHERE id = ?');
                    $sql->execute([password_hash($senha, PASSWORD_DEFAULT), $id]);
                }
                $usuarioId = $id;
            } else {
                $sql = db()->prepare('INSERT INTO usuario (empresa_id, nome, perfil, email, senha, status) VALUES (?, ?, ?, ?, ?, ?)');
                $sql->execute([$lojaId, $usuarioForm['nome'], $usuarioForm['perfil'], $usuarioForm['email'],
                    password_hash($senha, PASSWORD_DEFAULT), $usuarioForm['status']]);
                $usuarioId = (int) db()->lastInsertId();
            }

            // Usuário com perfil vendedor precisa de um cadastro de vendedor para registrar vendas
            if ($usuarioForm['perfil'] === 'vendedor') {
                $sql = db()->prepare('SELECT COUNT(*) FROM vendedor WHERE usuario_id = ?');
                $sql->execute([$usuarioId]);
                if ($sql->fetchColumn() == 0) {
                    $sql = db()->prepare('INSERT INTO vendedor (empresa_id, usuario_id, nome, status) VALUES (?, ?, ?, ?)');
                    $sql->execute([$lojaId, $usuarioId, $usuarioForm['nome'], $usuarioForm['status']]);
                }
            }
            db()->commit();

            if ($id === $eu['id']) {
                $_SESSION['usuario']['nome'] = $usuarioForm['nome'];
                $_SESSION['usuario']['email'] = $usuarioForm['email'];
            }
            flash('sucesso', $id ? 'Usuário atualizado.' : 'Usuário cadastrado.');
            redirecionar('configuracoes.php?aba=usuarios');
        }
        $editandoUsuario = $id;
    }

    // ---------- Aba Aparência ----------
    if ($acao === 'aparencia') {
        $aba = 'aparencia';
        $corPrimaria = strtoupper($_POST['cor_primaria'] ?? '');
        $corSecundaria = strtoupper($_POST['cor_secundaria'] ?? '');
        $novaLogo = null;

        if (!preg_match('/^#[0-9A-F]{6}$/', $corPrimaria)) {
            $erros['cor_primaria'] = 'Cor inválida.';
        }
        if (!preg_match('/^#[0-9A-F]{6}$/', $corSecundaria)) {
            $erros['cor_secundaria'] = 'Cor inválida.';
        }

        // Envio da logomarca (opcional)
        $arquivo = $_FILES['logo'] ?? null;
        if ($arquivo && $arquivo['error'] !== UPLOAD_ERR_NO_FILE) {
            $tiposAceitos = ['image/png' => 'png', 'image/jpeg' => 'jpg'];
            $tipo = $arquivo['error'] === UPLOAD_ERR_OK ? mime_content_type($arquivo['tmp_name']) : '';

            if ($arquivo['error'] === UPLOAD_ERR_INI_SIZE || $arquivo['size'] > 2 * 1024 * 1024) {
                $erros['logo'] = 'A imagem deve ter no máximo 2 MB.';
            } elseif (!isset($tiposAceitos[$tipo]) || !getimagesize($arquivo['tmp_name'])) {
                $erros['logo'] = 'Formato de imagem não aceito. Envie PNG ou JPG.';
            } else {
                $pasta = __DIR__ . '/uploads/logos';
                if (!is_dir($pasta)) {
                    mkdir($pasta, 0775, true);
                }
                // Nome criado pelo sistema (nunca o nome enviado pelo usuário)
                $nomeArquivo = 'loja' . $lojaId . '_' . time() . '.' . $tiposAceitos[$tipo];
                if (move_uploaded_file($arquivo['tmp_name'], $pasta . '/' . $nomeArquivo)) {
                    $novaLogo = 'uploads/logos/' . $nomeArquivo;
                } else {
                    $erros['logo'] = 'Não foi possível salvar a imagem.';
                }
            }
        }

        if (!$erros) {
            $removerLogo = isset($_POST['remover_logo']);
            $logoAntiga = $loja['logo_url'];
            $loja['cor_primaria'] = $corPrimaria;
            $loja['cor_secundaria'] = $corSecundaria;
            if ($novaLogo) {
                $loja['logo_url'] = $novaLogo;
            } elseif ($removerLogo) {
                $loja['logo_url'] = null;
            }

            $sql = db()->prepare('UPDATE empresa SET cor_primaria = ?, cor_secundaria = ?, logo_url = ? WHERE id = ?');
            $sql->execute([$loja['cor_primaria'], $loja['cor_secundaria'], $loja['logo_url'], $lojaId]);

            // Apaga o arquivo da logo antiga, se foi trocada ou removida
            if ($logoAntiga && $logoAntiga !== $loja['logo_url'] && str_starts_with($logoAntiga, 'uploads/logos/')) {
                @unlink(__DIR__ . '/' . $logoAntiga);
            }

            atualizar_loja_na_sessao($loja);
            flash('sucesso', 'Aparência atualizada.');
            redirecionar('configuracoes.php?aba=aparencia');
        }
    }
} elseif ($aba === 'usuarios' && $editandoUsuario) {
    $sql = db()->prepare('SELECT nome, email, perfil, status FROM usuario WHERE id = ? AND empresa_id = ?');
    $sql->execute([$editandoUsuario, $lojaId]);
    $usuarioForm = $sql->fetch();
    if (!$usuarioForm) {
        flash('erro', 'Usuário não encontrado.');
        redirecionar('configuracoes.php?aba=usuarios');
    }
}

// Lista de usuários da loja
$sql = db()->prepare('SELECT id, nome, email, perfil, status FROM usuario WHERE empresa_id = ? ORDER BY status DESC, nome');
$sql->execute([$lojaId]);
$usuarios = $sql->fetchAll();

$titulo = 'Configurações';
$menuAtivo = 'configuracoes';
require __DIR__ . '/../includes/topo.php';
?>

<div class="cabecalho">
    <div>
        <h1>Configurações</h1>
        <p>Dados da loja, usuários e aparência do sistema</p>
    </div>
</div>

<div class="linha">
    <nav class="lista-abas" aria-label="Seções das configurações">
        <?php foreach ($abas as $chave => $nome): ?>
            <a href="configuracoes.php?aba=<?= $chave ?>" class="aba<?= $chave === $aba ? ' ativa' : '' ?>"
                <?= $chave === $aba ? 'aria-current="page"' : '' ?>>
                <strong><?= e($nome) ?></strong>
                <span><?= e($descricoes[$chave]) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <section class="cartao largo">

        <?php if ($aba === 'perfil'): ?>
            <form method="post" class="formulario" novalidate>
                <?= campo_csrf() ?>
                <input type="hidden" name="acao" value="perfil">
                <h2>Perfil da loja</h2>
                <label class="campo">Razão social
                    <input name="razao_social" value="<?= e($loja['razao_social']) ?>" required>
                    <?= erro_campo($erros, 'razao_social') ?>
                </label>
                <div class="grade-campos">
                    <label class="campo">CNPJ
                        <input value="<?= e($loja['cnpj']) ?>" disabled>
                        <span class="campo-ajuda">Só o administrador da plataforma pode alterar.</span>
                    </label>
                    <label class="campo">Telefone
                        <input name="telefone" value="<?= e($loja['telefone']) ?>">
                    </label>
                </div>
                <label class="campo">E-mail
                    <input type="email" name="email" value="<?= e($loja['email']) ?>">
                    <?= erro_campo($erros, 'email') ?>
                </label>
                <label class="campo">Endereço
                    <input name="endereco" value="<?= e($loja['endereco']) ?>">
                </label>
                <div><button type="submit" class="botao">Salvar</button></div>
            </form>

        <?php elseif ($aba === 'usuarios'): ?>
            <div class="cartao-topo">
                <h2>Usuários e permissões</h2>
                <?php if ($editandoUsuario): ?>
                    <a href="configuracoes.php?aba=usuarios" class="botao botao-secundario"><?= icone('mais', 16) ?>Novo usuário</a>
                <?php endif; ?>
            </div>
            <div class="tabela-rolagem">
                <table class="tabela">
                    <thead><tr><th>Nome</th><th>E-mail</th><th>Perfil</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($usuarios as $u): ?>
                        <tr>
                            <td class="forte"><?= e($u['nome']) ?><?= $u['id'] === $eu['id'] ? ' <span class="suave">(você)</span>' : '' ?></td>
                            <td class="suave"><?= e($u['email']) ?></td>
                            <td><?= $u['perfil'] === 'administrador' ? 'Administrador' : 'Vendedor' ?></td>
                            <td><span class="selo <?= $u['status'] ? 'selo-sucesso' : 'selo-neutro' ?>"><?= $u['status'] ? 'Ativo' : 'Inativo' ?></span></td>
                            <td><a href="configuracoes.php?aba=usuarios&amp;editar=<?= (int) $u['id'] ?>#form-usuario">Editar</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="campo-ajuda" style="margin: 0">
                <strong>Administrador:</strong> acesso a tudo da loja. <strong>Vendedor:</strong> registra vendas,
                cadastra clientes e vê apenas as próprias vendas e metas.
            </p>

            <form method="post" id="form-usuario" class="formulario separador-topo"
                  action="configuracoes.php?aba=usuarios<?= $editandoUsuario ? '&amp;editar=' . $editandoUsuario : '' ?>" novalidate>
                <?= campo_csrf() ?>
                <input type="hidden" name="acao" value="usuario">
                <input type="hidden" name="id" value="<?= $editandoUsuario ?>">
                <h2><?= $editandoUsuario ? 'Editar usuário' : 'Novo usuário' ?></h2>
                <div class="grade-campos">
                    <label class="campo">Nome
                        <input name="nome" value="<?= e($usuarioForm['nome']) ?>" required>
                        <?= erro_campo($erros, 'nome') ?>
                    </label>
                    <label class="campo">E-mail de acesso
                        <input type="email" name="email" value="<?= e($usuarioForm['email']) ?>" required>
                        <?= erro_campo($erros, 'email') ?>
                    </label>
                    <label class="campo">Perfil
                        <select name="perfil">
                            <option value="vendedor" <?= $usuarioForm['perfil'] === 'vendedor' ? 'selected' : '' ?>>Vendedor</option>
                            <option value="administrador" <?= $usuarioForm['perfil'] === 'administrador' ? 'selected' : '' ?>>Administrador</option>
                        </select>
                        <?= erro_campo($erros, 'perfil') ?>
                    </label>
                    <label class="campo"><?= $editandoUsuario ? 'Nova senha' : 'Senha' ?>
                        <input type="password" name="senha" autocomplete="new-password">
                        <?php if ($editandoUsuario): ?><span class="campo-ajuda">Deixe em branco para manter a senha atual.</span><?php endif; ?>
                        <?= erro_campo($erros, 'senha') ?>
                    </label>
                </div>
                <label class="campo-check"><input type="checkbox" name="status" <?= $usuarioForm['status'] ? 'checked' : '' ?>> Usuário ativo</label>
                <div class="cabecalho-acoes">
                    <button type="submit" class="botao"><?= $editandoUsuario ? 'Salvar alterações' : 'Cadastrar usuário' ?></button>
                    <?php if ($editandoUsuario): ?>
                        <a href="configuracoes.php?aba=usuarios" class="botao botao-contorno">Cancelar</a>
                    <?php endif; ?>
                </div>
            </form>

        <?php else: ?>
            <form method="post" enctype="multipart/form-data" class="formulario" novalidate>
                <?= campo_csrf() ?>
                <input type="hidden" name="acao" value="aparencia">
                <h2>Aparência</h2>

                <div class="campo">Logomarca
                    <div class="logo-envio">
                        <?php if ($loja['logo_url']): ?>
                            <img src="<?= e($loja['logo_url']) ?>" alt="Logomarca atual da loja">
                        <?php else: ?>
                            <span class="suave">Nenhuma logo enviada. O sistema usa o ícone padrão.</span>
                        <?php endif; ?>
                        <input type="file" name="logo" accept="image/png, image/jpeg">
                        <span class="campo-ajuda">PNG ou JPG, até 2 MB. De preferência quadrada.</span>
                    </div>
                    <?= erro_campo($erros, 'logo') ?>
                    <?php if ($loja['logo_url']): ?>
                        <label class="campo-check" style="font-weight: 400"><input type="checkbox" name="remover_logo"> Remover a logo atual</label>
                    <?php endif; ?>
                </div>

                <div class="grade-campos">
                    <label class="campo">Cor primária
                        <input type="color" name="cor_primaria" value="<?= e($loja['cor_primaria'] ?: '#0284C7') ?>" class="seletor-cor">
                        <span class="campo-ajuda">Botões, menu ativo e destaques.</span>
                        <?= erro_campo($erros, 'cor_primaria') ?>
                    </label>
                    <label class="campo">Cor secundária
                        <input type="color" name="cor_secundaria" value="<?= e($loja['cor_secundaria'] ?: '#0F172A') ?>" class="seletor-cor">
                        <span class="campo-ajuda">Títulos e nome no menu. Use uma cor escura.</span>
                        <?= erro_campo($erros, 'cor_secundaria') ?>
                    </label>
                </div>
                <div><button type="submit" class="botao">Salvar aparência</button></div>
            </form>
        <?php endif; ?>
    </section>
</div>

<?php require __DIR__ . '/../includes/rodape.php'; ?>
