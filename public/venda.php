<?php
// Detalhes de uma venda + ações (UC05 - Editar venda):
//   - Pendente: o administrador edita, quita ou cancela; o vendedor da venda pode registrar a quitação
//   - Concluída: só o administrador pode cancelar (RN06)
//   - Cancelada: nenhuma alteração
// Cancelar devolve as peças ao estoque (RN14).

require __DIR__ . '/../includes/inicio.php';
$eu = exigir_login(['administrador', 'vendedor']);
$lojaId = empresa_id();
$ehAdmin = $eu['perfil'] === 'administrador';

$id = (int) ($_GET['id'] ?? 0);

/** Busca a venda, garantindo que é desta loja (e do próprio vendedor, se for vendedor). */
function buscar_venda(int $id, int $lojaId, array $eu): ?array
{
    $sql = db()->prepare(
        'SELECT v.*, c.nome AS cliente, c.cpf, c.contato, ve.nome AS vendedor, ve.usuario_id AS vendedor_usuario
         FROM venda v
         JOIN cliente c ON c.id = v.cliente_id
         JOIN vendedor ve ON ve.id = v.vendedor_id
         WHERE v.id = ? AND v.empresa_id = ?'
    );
    $sql->execute([$id, $lojaId]);
    $venda = $sql->fetch();
    if (!$venda || ($eu['perfil'] === 'vendedor' && (int) $venda['vendedor_usuario'] !== $eu['id'])) {
        return null;
    }
    return $venda;
}

$venda = buscar_venda($id, $lojaId, $eu);
if (!$venda) {
    flash('erro', 'Venda não encontrada.');
    redirecionar('vendas.php');
}

// ===================== Ações =====================
// Quitação: administrador ou o próprio vendedor da venda (buscar_venda já garante que é dele).
// Editar e cancelar: só administrador.

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();
    $acao = $_POST['acao'] ?? '';
    if (!$ehAdmin && $acao !== 'quitar') {
        flash('erro', 'Somente o administrador pode editar ou cancelar vendas.');
        redirecionar('venda.php?id=' . $id);
    }

    // Registrar quitação: o cliente pagou o saldo do crediário (RN15)
    if ($acao === 'quitar' && $venda['status'] === 'Pendente') {
        db()->prepare("UPDATE venda SET status = 'Concluída' WHERE id = ?")->execute([$id]);
        flash('sucesso', 'Quitação registrada. A venda agora está concluída.');
    }

    // Cancelar: devolve as peças ao estoque
    if ($acao === 'cancelar' && $venda['status'] !== 'Cancelada') {
        db()->beginTransaction();
        $sql = db()->prepare('SELECT produto_id, quantidade FROM item_venda WHERE venda_id = ?');
        $sql->execute([$id]);
        $devolve = db()->prepare('UPDATE produto SET estoque = estoque + ? WHERE id = ?');
        foreach ($sql->fetchAll() as $item) {
            $devolve->execute([$item['quantidade'], $item['produto_id']]);
        }
        db()->prepare("UPDATE venda SET status = 'Cancelada' WHERE id = ?")->execute([$id]);
        db()->commit();
        flash('sucesso', 'Venda cancelada. As peças voltaram para o estoque.');
    }

    redirecionar('venda.php?id=' . $id);
}

// ===================== Dados para a tela =====================

$sql = db()->prepare(
    'SELECT i.*, p.nome, p.codigo, p.tamanho
     FROM item_venda i JOIN produto p ON p.id = i.produto_id
     WHERE i.venda_id = ? ORDER BY i.id'
);
$sql->execute([$id]);
$itens = $sql->fetchAll();

$saldo = $venda['status'] === 'Pendente' ? $venda['valor_total'] - $venda['valor_entrada'] : 0;
$pecas = array_sum(array_column($itens, 'quantidade'));

$titulo = 'Venda ' . numero_venda($id);
$menuAtivo = 'vendas';
require __DIR__ . '/../includes/topo.php';
?>

<div class="cabecalho">
    <div>
        <a href="vendas.php">← Voltar para vendas</a>
        <h1 style="margin-top: 6px">
            Venda <?= numero_venda($id) ?>
            <span class="selo <?= classe_status($venda['status']) ?>" style="vertical-align: middle"><?= e($venda['status']) ?></span>
        </h1>
        <p><?= data_br($venda['data_venda'], true) ?> · vendedor(a) <?= e($venda['vendedor']) ?></p>
    </div>

    <?php if ($venda['status'] === 'Pendente' || ($ehAdmin && $venda['status'] === 'Concluída')): ?>
        <div class="cabecalho-acoes">
            <?php if ($venda['status'] === 'Pendente'): ?>
                <?php if ($ehAdmin): ?>
                    <a href="venda_nova.php?editar=<?= $id ?>" class="botao botao-contorno">Editar venda</a>
                <?php endif; ?>
                <form method="post" onsubmit="return confirm('Confirmar que o cliente pagou o saldo de <?= moeda($saldo) ?>?')">
                    <?= campo_csrf() ?>
                    <input type="hidden" name="acao" value="quitar">
                    <button type="submit" class="botao">Registrar quitação</button>
                </form>
            <?php endif; ?>
            <?php if ($ehAdmin): ?>
            <form method="post" onsubmit="return confirm('Cancelar esta venda? As peças voltam para o estoque e isso não pode ser desfeito.')">
                <?= campo_csrf() ?>
                <input type="hidden" name="acao" value="cancelar">
                <button type="submit" class="botao botao-perigo">Cancelar venda</button>
            </form>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<?php if ($venda['status'] === 'Concluída' && $ehAdmin): ?>
    <div class="alerta alerta-aviso">Venda concluída: não pode mais ser editada, apenas cancelada.</div>
<?php elseif ($venda['status'] === 'Cancelada'): ?>
    <div class="alerta alerta-erro">Venda cancelada: nenhuma alteração é permitida. As peças já voltaram para o estoque.</div>
<?php endif; ?>

<div class="linha">
    <section class="cartao largo">
        <h2>Peças (<?= $pecas ?>)</h2>
        <div class="tabela-rolagem">
            <table class="tabela">
                <thead><tr><th>Peça</th><th>Tam.</th><th class="centro">Qtd.</th><th>Valor unit.</th><th class="direita">Subtotal</th></tr></thead>
                <tbody>
                <?php foreach ($itens as $item): ?>
                    <tr>
                        <td>
                            <div class="pessoa"><span>
                                <strong><?= e($item['nome']) ?></strong>
                                <small><?= $item['codigo'] ? 'Cód. ' . e($item['codigo']) : '' ?></small>
                            </span></div>
                        </td>
                        <td><?= e($item['tamanho'] ?: '—') ?></td>
                        <td class="centro"><?= (int) $item['quantidade'] ?></td>
                        <td><?= moeda($item['valor_unitario']) ?></td>
                        <td class="direita forte"><?= moeda($item['subtotal']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <div class="estreito formulario">
        <section class="cartao">
            <h2>Cliente</h2>
            <div class="pessoa">
                <span class="avatar" aria-hidden="true"><?= e(iniciais($venda['cliente'])) ?></span>
                <span>
                    <strong><?= e($venda['cliente']) ?></strong>
                    <small><?= e(trim(($venda['cpf'] ? 'CPF ' . $venda['cpf'] : '') . ($venda['contato'] ? ' · ' . $venda['contato'] : ''), ' ·')) ?: 'Sem CPF ou contato' ?></small>
                </span>
            </div>
        </section>

        <section class="cartao">
            <h2>Pagamento</h2>
            <div class="linha-total"><span class="suave">Forma</span><strong><?= e($venda['tipo_pagamento']) ?></strong></div>
            <?php if ($venda['tipo_pagamento'] === 'Crediário'): ?>
                <div class="linha-total"><span class="suave">Entrada paga</span><span><?= moeda($venda['valor_entrada']) ?></span></div>
                <div class="linha-total">
                    <span class="suave">Saldo a pagar</span>
                    <strong class="<?= $saldo > 0 ? 'texto-aviso' : '' ?>"><?= match ($venda['status']) { 'Pendente' => moeda($saldo), 'Concluída' => 'Quitado', default => '—' } ?></strong>
                </div>
            <?php endif; ?>
            <div class="linha-total total-venda"><span>Total</span><strong><?= moeda($venda['valor_total']) ?></strong></div>
        </section>
    </div>
</div>

<?php require __DIR__ . '/../includes/rodape.php'; ?>
