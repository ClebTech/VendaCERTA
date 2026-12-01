<?php
// Sai do sistema e volta para o login

require __DIR__ . '/../includes/inicio.php';

encerrar_sessao();
flash('sucesso', 'Você saiu do sistema.');
redirecionar('index.php');
