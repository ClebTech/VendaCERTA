<?php
// Clientes (UC07 - Gerenciar clientes). Administrador e vendedor acessam.

require __DIR__ . '/../includes/inicio.php';
exigir_login(['administrador', 'vendedor']);
$lojaId = empresa_id();

$erros = [];
$editandoId = (int) ($_GET['editar'] ?? 0);
$form = ['nome' => '', 'cpf' => '', 'contato' => '', 'endereco' => '', 'numero' => '', 'bairro' => '', 'cidade' => '', 'status' => 1];

// ===================== Ações =====================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();
    $acao = $_POST['acao'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    if ($id) {
        $sql = db()->prepare('SELECT id FROM cliente WHERE id = ? AND empresa_id = ?');
        $sql->execute([$id, $lojaId]);
        if (!$sql->fetch()) {
            flash('erro', 'Cliente não encontrado.');
            redirecionar('clientes.php');
        }
    }

    if ($acao === 'status') {
        db()->prepare('UPDATE cliente SET status = NOT status WHERE id = ?')->execute([$id]);
        flash('sucesso', 'Situação do cliente atualizada.');
        redirecionar('clientes.php');
    }

    if ($acao === 'salvar') {
        foreach (['nome', 'cpf', 'contato', 'endereco', 'numero', 'bairro', 'cidade'] as $campo) {
            $form[$campo] = trim($_POST[$campo] ?? '');
        }
        $form['status'] = isset($_POST['status']) ? 1 : 0;

        if ($form['nome'] === '') {
            $erros['nome'] = 'Informe o nome do cliente.';
        }
        if ($form['cpf'] !== '') {
            if (!cpf_valido($form['cpf'])) {
                $erros['cpf'] = 'CPF inválido.'; // UC07 FA01
            } else {
                $form['cpf'] = formatar_cpf($form['cpf']);
                $sql = db()->prepare('SELECT COUNT(*) FROM cliente WHERE empresa_id = ? AND cpf = ? AND id <> ?');
                $sql->execute([$lojaId, $form['cpf'], $id]);
                if ($sql->fetchColumn() > 0) {
                    $erros['cpf'] = 'Este CPF já está cadastrado na loja.';
                }
            }
        }

        if (!$erros) {
            $valores = [
                $form['nome'], $form['cpf'] !== '' ? $form['cpf'] : null, $form['contato'],
                $form['endereco'], $form['numero'], $form['bairro'], $form['cidade'], $form['status'],
            ];
            if ($id) {
                $sql = db()->prepare(
                    'UPDATE cliente SET nome = ?, cpf = ?, contato = ?, endereco = ?, numero = ?, bairro = ?, cidade = ?, status = ?
                     WHERE id = ?'
                );
                $sql->execute([...$valores, $id]);
                flash('sucesso', 'Cliente atualizado.');
            } else {
                $sql = db()->prepare(
                    'INSERT INTO cliente (nome, cpf, contato, endereco, numero, bairro, cidade, status, empresa_id)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $sql->execute([...$valores, $lojaId]);
                flash('sucesso', 'Cliente cadastrado.');
            }
            redirecionar('clientes.php');
        }
        $editandoId = $id;
    }
} elseif ($editandoId) {
    $sql = db()->prepare('SELECT * FROM cliente WHERE id = ? AND empresa_id = ?');
    $sql->execute([$editandoId, $lojaId]);
    $cliente = $sql->fetch();
    if (!$cliente) {
        flash('erro', 'Cliente não encontrado.');
        redirecionar('clientes.php');
    }
    $form = array_merge($form, array_map(fn ($v) => $v ?? '', array_intersect_key($cliente, $form)));
}

// ===================== Listagem =====================

$busca = trim($_GET['q'] ?? '');
$where = 'c.empresa_id = ?';
$params = [$lojaId];
if ($busca !== '') {
    $where .= ' AND (c.nome LIKE ? OR c.cpf LIKE ?)';
    $params[] = "%$busca%";
    $params[] = "%$busca%";
}

$sql = db()->prepare("SELECT COUNT(*) FROM cliente c WHERE $where");
$sql->execute($params);
$total = (int) $sql->fetchColumn();

$porPagina = 15;
[$pagina, $paginas, $pular] = paginar($total, $porPagina);

// "A receber" = saldo das vendas no crediário ainda pendentes
$sql = db()->prepare(
    "SELECT c.*,
            (SELECT COALESCE(SUM(v.valor_total - v.valor_entrada), 0)
             FROM venda v WHERE v.cliente_id = c.id AND v.status = 'Pendente') AS a_receber
     FROM cliente c
     WHERE $where
     ORDER BY c.status DESC, c.nome
     LIMIT $porPagina OFFSET $pular"
);
$sql->execute($params);
$clientes = $sql->fetchAll();

$titulo = 'Clientes';
$menuAtivo = 'clientes';
require __DIR__ . '/../includes/topo.php';
?>

<div class="cabecalho">
    <div>
        <h1>Clientes</h1>
        <p>Cadastro dos clientes da loja</p>
    </div>
    <?php if ($editandoId): ?>
        <div class="cabecalho-acoes"><a href="clientes.php" class="botao"><?= icone('mais', 16) ?>Novo cliente</a></div>
    <?php endif; ?>
</div>

<div class="linha">
    <section class="cartao largo">
        <form method="get" class="barra-filtros" style="padding: 0">
            <input class="entrada" type="search" name="q" value="<?= e($busca) ?>" placeholder="Buscar por nome ou CPF" aria-label="Buscar" style="flex-grow: 3">
            <button type="submit" class="botao botao-secundario">Buscar</button>
        </form>

        <div class="tabela-rolagem">
            <table class="tabela">
                <thead><tr><th>Cliente</th><th>Contato</th><th>Cidade</th><th>A receber</th><th>Ações</th></tr></thead>
                <tbody>
                <?php foreach ($clientes as $c): ?>
                    <tr>
                        <td>
                            <div class="pessoa"><span>
                                <strong><?= e($c['nome']) ?><?php if (!$c['status']): ?> <span class="selo selo-neutro">Inativo</span><?php endif; ?></strong>
                                <small><?= $c['cpf'] ? 'CPF ' . e($c['cpf']) : 'Sem CPF' ?></small>
                            </span></div>
                        </td>
                        <td><?= e($c['contato'] ?: '—') ?></td>
                        <td><?= e($c['cidade'] ?: '—') ?></td>
                        <td><?= $c['a_receber'] > 0 ? '<span class="texto-aviso">' . moeda($c['a_receber']) . '</span>' : '—' ?></td>
                        <td class="acoes">
                            <div class="acoes-links">
                                <a href="clientes.php?editar=<?= (int) $c['id'] ?>">Editar</a>
                                <form method="post">
                                    <?= campo_csrf() ?>
                                    <input type="hidden" name="acao" value="status">
                                    <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                                    <button type="submit" class="botao-link<?= $c['status'] ? ' perigo' : '' ?>"><?= $c['status'] ? 'Inativar' : 'Ativar' ?></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$clientes): ?>
                    <tr><td colspan="5" class="tabela-vazia">Nenhum cliente encontrado.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?= links_paginacao($pagina, $paginas, $total, $porPagina, 'clientes') ?>
    </section>

    <form method="post" action="clientes.php<?= $editandoId ? '?editar=' . $editandoId : '' ?>" class="cartao estreito formulario" novalidate>
        <?= campo_csrf() ?>
        <input type="hidden" name="acao" value="salvar">
        <input type="hidden" name="id" value="<?= $editandoId ?>">
        <h2><?= $editandoId ? 'Editar cliente' : 'Novo cliente' ?></h2>

        <label class="campo">Nome
            <input name="nome" value="<?= e($form['nome']) ?>" placeholder="Nome completo" required>
            <?= erro_campo($erros, 'nome') ?>
        </label>
        <div class="grade-campos">
            <label class="campo">CPF
                <input name="cpf" value="<?= e($form['cpf']) ?>" placeholder="000.000.000-00" inputmode="numeric">
                <?= erro_campo($erros, 'cpf') ?>
            </label>
            <label class="campo">Contato
                <input name="contato" value="<?= e($form['contato']) ?>" placeholder="(00) 00000-0000">
            </label>
        </div>
        <label class="campo">Endereço
            <input name="endereco" value="<?= e($form['endereco']) ?>" placeholder="Rua / avenida">
        </label>
        <div class="grade-campos">
            <label class="campo">Número
                <input name="numero" value="<?= e($form['numero']) ?>" placeholder="123 ou S/N" maxlength="10">
            </label>
            <label class="campo">Bairro
                <input name="bairro" value="<?= e($form['bairro']) ?>">
            </label>
        </div>
        <label class="campo">Cidade
            <input name="cidade" value="<?= e($form['cidade']) ?>">
        </label>
        <label class="campo-check"><input type="checkbox" name="status" <?= $form['status'] ? 'checked' : '' ?>> Cliente ativo</label>

        <div class="cabecalho-acoes">
            <button type="submit" class="botao"><?= $editandoId ? 'Salvar alterações' : 'Salvar cliente' ?></button>
            <?php if ($editandoId): ?><a href="clientes.php" class="botao botao-contorno">Cancelar</a><?php endif; ?>
        </div>
    </form>
</div>

<?php require __DIR__ . '/../includes/rodape.php'; ?>
