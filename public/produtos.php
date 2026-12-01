<?php
// Produtos (UC08 - Gerenciar produtos). Peças de roupa da loja. Só o administrador acessa.

require __DIR__ . '/../includes/inicio.php';
exigir_login(['administrador']);
$lojaId = empresa_id();

const ESTOQUE_BAIXO = 3; // a partir de quantas peças o estoque aparece em destaque

$erros = [];
$editandoId = (int) ($_GET['editar'] ?? 0);
$form = ['codigo' => '', 'nome' => '', 'categoria' => '', 'tamanho' => '', 'preco_venda' => '', 'estoque' => '0', 'descricao' => '', 'status' => 1];

// ===================== Ações =====================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();
    $acao = $_POST['acao'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    // Confere que o produto é desta loja
    if ($id) {
        $sql = db()->prepare('SELECT id FROM produto WHERE id = ? AND empresa_id = ?');
        $sql->execute([$id, $lojaId]);
        if (!$sql->fetch()) {
            flash('erro', 'Produto não encontrado.');
            redirecionar('produtos.php');
        }
    }

    if ($acao === 'status') {
        db()->prepare('UPDATE produto SET status = NOT status WHERE id = ?')->execute([$id]);
        flash('sucesso', 'Situação do produto atualizada.');
        redirecionar('produtos.php?' . http_build_query(array_diff_key($_GET, ['editar' => 1])));
    }

    if ($acao === 'salvar') {
        foreach (['codigo', 'nome', 'categoria', 'tamanho', 'preco_venda', 'estoque', 'descricao'] as $campo) {
            $form[$campo] = trim($_POST[$campo] ?? '');
        }
        $form['codigo'] = mb_strtoupper($form['codigo']);
        $form['tamanho'] = mb_strtoupper($form['tamanho']);
        $form['status'] = isset($_POST['status']) ? 1 : 0;
        $preco = valor_para_numero($form['preco_venda']);

        if ($form['nome'] === '') {
            $erros['nome'] = 'Informe o nome da peça.';
        }
        if ($preco <= 0) {
            $erros['preco_venda'] = 'O preço deve ser maior que zero.'; // CT04
        }
        if (!preg_match('/^\d+$/', $form['estoque'])) {
            $erros['estoque'] = 'Informe uma quantidade inteira, zero ou mais.';
        }
        if ($form['codigo'] !== '') {
            $sql = db()->prepare('SELECT COUNT(*) FROM produto WHERE empresa_id = ? AND codigo = ? AND id <> ?');
            $sql->execute([$lojaId, $form['codigo'], $id]);
            if ($sql->fetchColumn() > 0) {
                $erros['codigo'] = 'Já existe outro produto com este código.';
            }
        }

        if (!$erros) {
            $valores = [
                $form['codigo'] !== '' ? $form['codigo'] : null,
                $form['nome'], $form['categoria'], $form['tamanho'], $preco,
                (int) $form['estoque'], $form['descricao'], $form['status'],
            ];
            if ($id) {
                $sql = db()->prepare(
                    'UPDATE produto SET codigo = ?, nome = ?, categoria = ?, tamanho = ?, preco_venda = ?, estoque = ?, descricao = ?, status = ?
                     WHERE id = ?'
                );
                $sql->execute([...$valores, $id]);
                flash('sucesso', 'Produto atualizado.');
            } else {
                $sql = db()->prepare(
                    'INSERT INTO produto (codigo, nome, categoria, tamanho, preco_venda, estoque, descricao, status, empresa_id)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $sql->execute([...$valores, $lojaId]);
                flash('sucesso', 'Produto cadastrado.');
            }
            redirecionar('produtos.php');
        }
        $editandoId = $id;
    }
} elseif ($editandoId) {
    $sql = db()->prepare('SELECT * FROM produto WHERE id = ? AND empresa_id = ?');
    $sql->execute([$editandoId, $lojaId]);
    $produto = $sql->fetch();
    if (!$produto) {
        flash('erro', 'Produto não encontrado.');
        redirecionar('produtos.php');
    }
    $form = array_merge($form, array_intersect_key($produto, $form));
    $form['preco_venda'] = numero_para_campo($produto['preco_venda']);
}

// ===================== Listagem com filtros =====================

$busca = trim($_GET['q'] ?? '');
$categoriaFiltro = trim($_GET['categoria'] ?? '');
$situacao = $_GET['situacao'] ?? '';

$where = ['empresa_id = ?'];
$params = [$lojaId];
if ($busca !== '') {
    $where[] = '(nome LIKE ? OR codigo LIKE ?)';
    $params[] = "%$busca%";
    $params[] = "%$busca%";
}
if ($categoriaFiltro !== '') {
    $where[] = 'categoria = ?';
    $params[] = $categoriaFiltro;
}
if ($situacao === 'ativos') {
    $where[] = 'status = 1';
} elseif ($situacao === 'inativos') {
    $where[] = 'status = 0';
} elseif ($situacao === 'estoque_baixo') {
    $where[] = 'status = 1 AND estoque <= ' . ESTOQUE_BAIXO;
}
$whereSql = implode(' AND ', $where);

$sql = db()->prepare("SELECT COUNT(*) FROM produto WHERE $whereSql");
$sql->execute($params);
$total = (int) $sql->fetchColumn();

$porPagina = 15;
[$pagina, $paginas, $pular] = paginar($total, $porPagina);

$sql = db()->prepare("SELECT * FROM produto WHERE $whereSql ORDER BY status DESC, nome LIMIT $porPagina OFFSET $pular");
$sql->execute($params);
$produtos = $sql->fetchAll();

// Categorias para o filtro e para as sugestões do formulário
$sql = db()->prepare("SELECT DISTINCT categoria FROM produto WHERE empresa_id = ? AND categoria <> '' ORDER BY categoria");
$sql->execute([$lojaId]);
$categoriasUsadas = $sql->fetchAll(PDO::FETCH_COLUMN);
$sugestoes = array_unique(array_merge($categoriasUsadas,
    ['Camisetas', 'Blusas', 'Calças', 'Shorts e bermudas', 'Saias', 'Vestidos', 'Jaquetas e casacos', 'Moda íntima', 'Acessórios']));

$titulo = 'Produtos';
$menuAtivo = 'produtos';
require __DIR__ . '/../includes/topo.php';
?>

<div class="cabecalho">
    <div>
        <h1>Produtos</h1>
        <p>Peças de roupa da loja, com preço e estoque</p>
    </div>
    <?php if ($editandoId): ?>
        <div class="cabecalho-acoes"><a href="produtos.php" class="botao"><?= icone('mais', 16) ?>Novo produto</a></div>
    <?php endif; ?>
</div>

<div class="linha">
    <section class="cartao largo">
        <form method="get" class="barra-filtros" style="padding: 0">
            <input class="entrada" type="search" name="q" value="<?= e($busca) ?>" placeholder="Buscar por nome ou código" aria-label="Buscar" style="flex-grow: 2">
            <select class="entrada" name="categoria" aria-label="Categoria">
                <option value="">Todas as categorias</option>
                <?php foreach ($categoriasUsadas as $c): ?>
                    <option <?= $c === $categoriaFiltro ? 'selected' : '' ?>><?= e($c) ?></option>
                <?php endforeach; ?>
            </select>
            <select class="entrada" name="situacao" aria-label="Situação">
                <option value="">Todos</option>
                <option value="ativos" <?= $situacao === 'ativos' ? 'selected' : '' ?>>Só ativos</option>
                <option value="inativos" <?= $situacao === 'inativos' ? 'selected' : '' ?>>Só inativos</option>
                <option value="estoque_baixo" <?= $situacao === 'estoque_baixo' ? 'selected' : '' ?>>Estoque baixo</option>
            </select>
            <button type="submit" class="botao botao-secundario">Filtrar</button>
        </form>

        <div class="tabela-rolagem">
            <table class="tabela">
                <thead><tr><th>Produto</th><th>Categoria</th><th>Tam.</th><th>Preço</th><th class="centro">Estoque</th><th>Ações</th></tr></thead>
                <tbody>
                <?php foreach ($produtos as $p): ?>
                    <tr>
                        <td>
                            <div class="pessoa"><span>
                                <strong><?= e($p['nome']) ?><?php if (!$p['status']): ?> <span class="selo selo-neutro">Inativo</span><?php endif; ?></strong>
                                <small><?= $p['codigo'] ? 'Cód. ' . e($p['codigo']) : 'Sem código' ?></small>
                            </span></div>
                        </td>
                        <td><?= e($p['categoria'] ?: '—') ?></td>
                        <td><?= e($p['tamanho'] ?: '—') ?></td>
                        <td class="forte"><?= moeda($p['preco_venda']) ?></td>
                        <td class="centro">
                            <?php if ($p['status'] && $p['estoque'] <= ESTOQUE_BAIXO): ?>
                                <span class="selo selo-aviso" title="Estoque baixo"><?= (int) $p['estoque'] ?></span>
                            <?php else: ?>
                                <?= (int) $p['estoque'] ?>
                            <?php endif; ?>
                        </td>
                        <td class="acoes">
                            <div class="acoes-links">
                                <a href="produtos.php?editar=<?= (int) $p['id'] ?>">Editar</a>
                                <form method="post">
                                    <?= campo_csrf() ?>
                                    <input type="hidden" name="acao" value="status">
                                    <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                    <button type="submit" class="botao-link<?= $p['status'] ? ' perigo' : '' ?>"><?= $p['status'] ? 'Inativar' : 'Ativar' ?></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$produtos): ?>
                    <tr><td colspan="6" class="tabela-vazia">Nenhum produto encontrado.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?= links_paginacao($pagina, $paginas, $total, $porPagina, 'produtos') ?>
    </section>

    <form method="post" action="produtos.php<?= $editandoId ? '?editar=' . $editandoId : '' ?>" class="cartao estreito formulario" novalidate>
        <?= campo_csrf() ?>
        <input type="hidden" name="acao" value="salvar">
        <input type="hidden" name="id" value="<?= $editandoId ?>">
        <h2><?= $editandoId ? 'Editar produto' : 'Novo produto' ?></h2>

        <div class="grade-campos">
            <label class="campo">Código
                <input name="codigo" value="<?= e($form['codigo']) ?>" placeholder="CAM-010">
                <?= erro_campo($erros, 'codigo') ?>
            </label>
            <label class="campo">Tamanho
                <input name="tamanho" value="<?= e($form['tamanho']) ?>" placeholder="P, M, G, 38…" maxlength="10">
            </label>
        </div>
        <label class="campo">Nome
            <input name="nome" value="<?= e($form['nome']) ?>" placeholder="Camiseta gola V" required>
            <?= erro_campo($erros, 'nome') ?>
        </label>
        <label class="campo">Categoria
            <input name="categoria" value="<?= e($form['categoria']) ?>" list="lista-categorias" placeholder="Escolha ou digite">
            <datalist id="lista-categorias">
                <?php foreach ($sugestoes as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?>
            </datalist>
        </label>
        <div class="grade-campos">
            <label class="campo">Preço de venda (R$)
                <input name="preco_venda" value="<?= e($form['preco_venda']) ?>" placeholder="0,00" inputmode="decimal" required>
                <?= erro_campo($erros, 'preco_venda') ?>
            </label>
            <label class="campo">Estoque
                <input name="estoque" type="number" min="0" step="1" value="<?= e((string) $form['estoque']) ?>" required>
                <?= erro_campo($erros, 'estoque') ?>
            </label>
        </div>
        <label class="campo">Descrição
            <textarea name="descricao" rows="3" placeholder="Tecido, modelo, cor…"><?= e($form['descricao']) ?></textarea>
        </label>
        <label class="campo-check"><input type="checkbox" name="status" <?= $form['status'] ? 'checked' : '' ?>> Produto ativo (aparece na hora da venda)</label>

        <div class="cabecalho-acoes">
            <button type="submit" class="botao"><?= $editandoId ? 'Salvar alterações' : 'Salvar produto' ?></button>
            <?php if ($editandoId): ?><a href="produtos.php" class="botao botao-contorno">Cancelar</a><?php endif; ?>
        </div>
    </form>
</div>

<?php require __DIR__ . '/../includes/rodape.php'; ?>
