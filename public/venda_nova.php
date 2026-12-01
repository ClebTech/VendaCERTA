<?php
// Nova venda (UC03 - Cadastrar venda) e edição de venda pendente (UC05).
// Várias peças por venda, baixa automática no estoque e crediário com entrada.
// Tudo é gravado numa transação: se algo falhar (ex.: estoque acabou), nada é salvo.
// Edição: venda_nova.php?editar=ID (só administrador e só venda Pendente, RN06).

require __DIR__ . '/../includes/inicio.php';
$eu = exigir_login(['administrador', 'vendedor']);
$lojaId = empresa_id();

const FORMAS_PAGAMENTO = ['Dinheiro', 'Pix', 'Cartão de débito', 'Cartão de crédito', 'Crediário'];

// ---------- Modo edição ----------
$editandoId = (int) ($_GET['editar'] ?? 0);
$vendaOriginal = null;
$itensOriginais = []; // [produto_id => quantidade] da venda antes da edição
if ($editandoId) {
    if ($eu['perfil'] !== 'administrador') {
        flash('erro', 'Somente o administrador pode alterar vendas.');
        redirecionar('venda.php?id=' . $editandoId);
    }
    $sql = db()->prepare('SELECT * FROM venda WHERE id = ? AND empresa_id = ?');
    $sql->execute([$editandoId, $lojaId]);
    $vendaOriginal = $sql->fetch();
    if (!$vendaOriginal || $vendaOriginal['status'] !== 'Pendente') {
        flash('erro', 'Só vendas pendentes podem ser editadas.');
        redirecionar($vendaOriginal ? 'venda.php?id=' . $editandoId : 'vendas.php');
    }
    $sql = db()->prepare('SELECT produto_id, SUM(quantidade) FROM item_venda WHERE venda_id = ? GROUP BY produto_id');
    $sql->execute([$editandoId]);
    $itensOriginais = array_map('intval', $sql->fetchAll(PDO::FETCH_KEY_PAIR));
}

// Vendedor logado: a venda é sempre dele. Administrador: escolhe o vendedor.
$meuVendedorId = null;
if ($eu['perfil'] === 'vendedor') {
    $sql = db()->prepare('SELECT id FROM vendedor WHERE usuario_id = ? AND empresa_id = ? AND status = 1');
    $sql->execute([$eu['id'], $lojaId]);
    $meuVendedorId = $sql->fetchColumn() ?: null;
}

// Dados para os campos de escolha
$sql = db()->prepare('SELECT id, nome, cpf FROM cliente WHERE empresa_id = ? AND status = 1 ORDER BY nome');
$sql->execute([$lojaId]);
$clientes = $sql->fetchAll();

$sql = db()->prepare('SELECT id, nome FROM vendedor WHERE empresa_id = ? AND status = 1 ORDER BY nome');
$sql->execute([$lojaId]);
$vendedores = $sql->fetchAll();

$sql = db()->prepare('SELECT id, nome, codigo, tamanho, preco_venda, estoque FROM produto WHERE empresa_id = ? AND status = 1 ORDER BY nome, tamanho');
$sql->execute([$lojaId]);
$produtos = $sql->fetchAll();
// Na edição, as peças que já estão nesta venda contam como disponíveis (elas voltam ao estoque ao salvar)
foreach ($produtos as &$p) {
    $p['estoque'] += $itensOriginais[$p['id']] ?? 0;
}
unset($p);
$produtosPorId = array_column($produtos, null, 'id');

$erros = [];
$form = ['cliente_id' => '', 'vendedor_id' => $meuVendedorId ?? '', 'tipo_pagamento' => 'Dinheiro', 'valor_entrada' => ''];
$itensForm = []; // [produto_id => quantidade]

if ($vendaOriginal && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $form = [
        'cliente_id' => $vendaOriginal['cliente_id'],
        'vendedor_id' => $vendaOriginal['vendedor_id'],
        'tipo_pagamento' => $vendaOriginal['tipo_pagamento'],
        'valor_entrada' => $vendaOriginal['tipo_pagamento'] === 'Crediário' ? numero_para_campo($vendaOriginal['valor_entrada']) : '',
    ];
    $itensForm = $itensOriginais;
}

// ===================== Gravar a venda =====================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();

    $form['cliente_id'] = (int) ($_POST['cliente_id'] ?? 0);
    $form['vendedor_id'] = $editandoId ? (int) ($_POST['vendedor_id'] ?? 0) : ($meuVendedorId ?? (int) ($_POST['vendedor_id'] ?? 0));
    $form['tipo_pagamento'] = $_POST['tipo_pagamento'] ?? '';
    $form['valor_entrada'] = trim($_POST['valor_entrada'] ?? '');

    // Junta as peças repetidas (mesmo produto adicionado duas vezes)
    foreach ($_POST['produto_id'] ?? [] as $i => $produtoId) {
        $produtoId = (int) $produtoId;
        $quantidade = (int) ($_POST['quantidade'][$i] ?? 0);
        if ($produtoId && $quantidade > 0) {
            $itensForm[$produtoId] = ($itensForm[$produtoId] ?? 0) + $quantidade;
        }
    }

    // --- Validações ---
    if (!in_array($form['cliente_id'], array_column($clientes, 'id'))) {
        $erros[] = 'Escolha o cliente.';
    }
    if (!$editandoId && $eu['perfil'] === 'vendedor' && !$meuVendedorId) {
        $erros[] = 'Seu usuário não está ligado a um vendedor ativo. Fale com o administrador da loja.';
    } elseif (!in_array($form['vendedor_id'], array_column($vendedores, 'id'))) {
        $erros[] = 'Escolha o vendedor.';
    }
    if (!in_array($form['tipo_pagamento'], FORMAS_PAGAMENTO, true)) {
        $erros[] = 'Escolha a forma de pagamento.';
    }
    if (!$itensForm) {
        $erros[] = 'Adicione pelo menos uma peça à venda.';
    }

    // Total calculado pelos preços do banco (nunca pelos valores enviados pela tela)
    $total = 0;
    foreach ($itensForm as $produtoId => $quantidade) {
        if (!isset($produtosPorId[$produtoId])) {
            $erros[] = 'Um dos produtos não está mais disponível. Remova-o e tente de novo.';
            continue;
        }
        $produto = $produtosPorId[$produtoId];
        if ($quantidade > $produto['estoque']) {
            // UC03 FA01 - Estoque insuficiente
            $erros[] = 'Estoque insuficiente para “' . $produto['nome'] . '” (disponível: ' . $produto['estoque'] . ').';
        }
        $total += $quantidade * $produto['preco_venda'];
    }

    // Crediário: entrada entre zero e o total (RN15)
    $entrada = 0.0;
    if ($form['tipo_pagamento'] === 'Crediário') {
        $entrada = valor_para_numero($form['valor_entrada']);
        if ($entrada < 0 || $entrada > $total) {
            $erros[] = 'A entrada deve ser de zero até o valor total da venda (' . moeda($total) . ').';
        }
    }
    $status = ($form['tipo_pagamento'] === 'Crediário' && $entrada < $total) ? 'Pendente' : 'Concluída';

    if (!$erros) {
        try {
            db()->beginTransaction();

            if ($editandoId) {
                // Edição: devolve ao estoque as peças antigas e apaga os itens; depois grava os novos abaixo
                $devolve = db()->prepare('UPDATE produto SET estoque = estoque + ? WHERE id = ?');
                foreach ($itensOriginais as $produtoId => $quantidade) {
                    $devolve->execute([$quantidade, $produtoId]);
                }
                db()->prepare('DELETE FROM item_venda WHERE venda_id = ?')->execute([$editandoId]);

                $sql = db()->prepare(
                    'UPDATE venda SET cliente_id = ?, vendedor_id = ?, valor_total = ?, tipo_pagamento = ?, status = ?, valor_entrada = ?
                     WHERE id = ?'
                );
                $sql->execute([$form['cliente_id'], $form['vendedor_id'], round($total, 2), $form['tipo_pagamento'], $status, round($entrada, 2), $editandoId]);
                $vendaId = $editandoId;
            } else {
                $sql = db()->prepare(
                    'INSERT INTO venda (empresa_id, cliente_id, vendedor_id, valor_total, tipo_pagamento, status, valor_entrada)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $sql->execute([$lojaId, $form['cliente_id'], $form['vendedor_id'], round($total, 2), $form['tipo_pagamento'], $status, round($entrada, 2)]);
                $vendaId = (int) db()->lastInsertId();
            }

            $baixaEstoque = db()->prepare('UPDATE produto SET estoque = estoque - ? WHERE id = ? AND empresa_id = ? AND estoque >= ?');
            $insereItem = db()->prepare(
                'INSERT INTO item_venda (venda_id, produto_id, quantidade, valor_unitario, subtotal) VALUES (?, ?, ?, ?, ?)'
            );

            foreach ($itensForm as $produtoId => $quantidade) {
                $produto = $produtosPorId[$produtoId];

                // Baixa no estoque (RN14). O "estoque >= ?" garante que duas vendas ao mesmo tempo
                // não deixem o estoque negativo: se não sobrou, nenhuma linha é alterada.
                $baixaEstoque->execute([$quantidade, $produtoId, $lojaId, $quantidade]);
                if ($baixaEstoque->rowCount() === 0) {
                    throw new RuntimeException('Estoque insuficiente para “' . $produto['nome'] . '”. Outra venda pode ter usado as últimas peças.');
                }

                $insereItem->execute([$vendaId, $produtoId, $quantidade, $produto['preco_venda'], round($quantidade * $produto['preco_venda'], 2)]);
            }

            db()->commit();

            if ($editandoId) {
                flash('sucesso', sprintf('Venda %s atualizada (%s) com status “%s”.', numero_venda($vendaId), moeda($total), $status));
                redirecionar('venda.php?id=' . $vendaId);
            }
            flash('sucesso', sprintf('Venda %s registrada (%s) com status “%s”.', numero_venda($vendaId), moeda($total), $status));
            redirecionar('vendas.php');
        } catch (RuntimeException $erro) {
            db()->rollBack();
            $erros[] = $erro->getMessage();
        }
    }
}

// Itens já escolhidos (quando a tela volta com erro), para o JavaScript remontar a lista
$itensIniciais = [];
foreach ($itensForm as $produtoId => $quantidade) {
    if (isset($produtosPorId[$produtoId])) {
        $itensIniciais[] = ['id' => $produtoId, 'quantidade' => $quantidade];
    }
}

// Lista de produtos para o JavaScript (preço e estoque para calcular o total na tela)
$produtosJs = array_map(fn ($p) => [
    'id' => (int) $p['id'],
    'nome' => $p['nome'],
    'codigo' => $p['codigo'],
    'tamanho' => $p['tamanho'],
    'preco' => (float) $p['preco_venda'],
    'estoque' => (int) $p['estoque'],
], $produtos);

$titulo = $editandoId ? 'Editar venda ' . numero_venda($editandoId) : 'Nova venda';
$menuAtivo = 'vendas';
require __DIR__ . '/../includes/topo.php';
?>

<div class="cabecalho">
    <div>
        <a href="<?= $editandoId ? 'venda.php?id=' . $editandoId : 'vendas.php' ?>">← Voltar</a>
        <h1 style="margin-top: 6px"><?= e($titulo) ?></h1>
    </div>
</div>

<form method="post" class="cartao-venda" id="form-venda" novalidate>
    <?= campo_csrf() ?>
    <div class="modal-topo"><h2><?= icone('vendas', 20) ?> <?= e($titulo) ?></h2></div>

    <div class="modal-corpo">
        <?php if ($erros): ?>
            <div class="alerta alerta-erro" role="alert" style="margin-bottom: 16px">
                <?php foreach ($erros as $erro): ?><div><?= e($erro) ?></div><?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="linha">
            <div class="largo formulario">
                <div class="grade-campos">
                    <label class="campo">Cliente
                        <select name="cliente_id" required>
                            <option value="">Escolha o cliente</option>
                            <?php foreach ($clientes as $c): ?>
                                <option value="<?= (int) $c['id'] ?>" <?= (int) $form['cliente_id'] === (int) $c['id'] ? 'selected' : '' ?>>
                                    <?= e($c['nome'] . ($c['cpf'] ? ' — ' . $c['cpf'] : '')) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <span class="campo-ajuda">Não está na lista? <a href="clientes.php" target="_blank">Cadastrar cliente</a></span>
                    </label>
                    <label class="campo">Vendedor
                        <?php if ($meuVendedorId && !$editandoId): ?>
                            <input value="<?= e($eu['nome']) ?>" disabled>
                        <?php else: ?>
                            <select name="vendedor_id" required>
                                <option value="">Escolha o vendedor</option>
                                <?php foreach ($vendedores as $v): ?>
                                    <option value="<?= (int) $v['id'] ?>" <?= (int) $form['vendedor_id'] === (int) $v['id'] ? 'selected' : '' ?>><?= e($v['nome']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                    </label>
                </div>

                <div class="adicionar-item">
                    <label class="campo" style="flex: 3 1 220px">Produto
                        <select id="escolha-produto">
                            <option value="">Selecione o produto</option>
                            <?php foreach ($produtos as $p): ?>
                                <option value="<?= (int) $p['id'] ?>" <?= $p['estoque'] < 1 ? 'disabled' : '' ?>>
                                    <?= e($p['nome'] . ($p['tamanho'] ? ' · ' . $p['tamanho'] : '') . ' — ' . moeda($p['preco_venda'])
                                        . ($p['estoque'] < 1 ? ' (sem estoque)' : ' (' . $p['estoque'] . ' em estoque)')) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="campo" style="flex: 1 1 80px">Qtd.
                        <input type="number" id="escolha-quantidade" value="1" min="1" step="1">
                    </label>
                    <button type="button" class="botao botao-secundario" id="botao-adicionar">Adicionar</button>
                </div>
                <div class="alerta alerta-aviso" id="aviso-item" role="status" hidden></div>

                <div class="tabela-rolagem">
                    <table class="tabela">
                        <thead><tr><th>Peça</th><th>Tam.</th><th class="centro">Qtd.</th><th>Valor unit.</th><th>Subtotal</th><th></th></tr></thead>
                        <tbody id="itens-venda">
                            <tr id="sem-itens"><td colspan="6" class="tabela-vazia">Nenhuma peça adicionada.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="estreito caixa-pagamento">
                <span class="campo" style="margin: 0">Forma de pagamento</span>
                <div class="opcoes-pagamento" role="radiogroup" aria-label="Forma de pagamento">
                    <?php foreach (FORMAS_PAGAMENTO as $forma): ?>
                        <label class="opcao">
                            <input type="radio" name="tipo_pagamento" value="<?= e($forma) ?>" <?= $form['tipo_pagamento'] === $forma ? 'checked' : '' ?>>
                            <span><?= e($forma) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>

                <div id="area-crediario" class="formulario" hidden>
                    <label class="campo">Valor de entrada (R$)
                        <input name="valor_entrada" id="valor-entrada" value="<?= e($form['valor_entrada']) ?>" placeholder="0,00" inputmode="decimal">
                    </label>
                    <div class="linha-total"><span>Saldo a pagar</span><strong id="saldo">R$ 0,00</strong></div>
                    <span class="campo-ajuda texto-aviso" style="font-weight: 400">Com saldo a pagar, a venda fica “Pendente” até a quitação.</span>
                </div>

                <div class="linha-total total-venda">
                    <span>Total <small id="qtd-pecas">(0 peças)</small></span>
                    <strong id="total">R$ 0,00</strong>
                </div>
            </div>
        </div>
    </div>

    <div class="modal-rodape">
        <a href="<?= $editandoId ? 'venda.php?id=' . $editandoId : 'vendas.php' ?>" class="botao botao-contorno">Cancelar</a>
        <button type="submit" class="botao"><?= $editandoId ? 'Salvar alterações' : 'Salvar venda' ?></button>
    </div>
</form>

<script>
    // Dados vindos do PHP para a tela calcular total e saldo enquanto o usuário monta a venda.
    // (Os valores são conferidos de novo no servidor na hora de salvar.)
    const PRODUTOS = <?= json_encode($produtosJs, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    const ITENS_INICIAIS = <?= json_encode($itensIniciais) ?>;
</script>
<script src="js/venda.js?v=<?= filemtime(__DIR__ . '/js/venda.js') ?>"></script>

<?php require __DIR__ . '/../includes/rodape.php'; ?>
