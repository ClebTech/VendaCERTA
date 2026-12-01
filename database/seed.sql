-- Garante que os acentos deste arquivo sejam lidos corretamente (UTF-8)
SET NAMES utf8mb4;

-- VendaCerta - dados de TESTE (não usar em produção)
-- Cria o administrador da plataforma, uma loja de exemplo e alguns usuários.
--
-- Senhas:
--   admin@vendacerta.com      → admin123  (administrador da plataforma)
--   clebson@lojaexemplo.com   → 123456    (administrador da loja)
--   allana@lojaexemplo.com    → 123456    (vendedora)
--   rafael@lojaexemplo.com    → 123456    (vendedor INATIVO, para testar o bloqueio)

USE vendacerta;

INSERT INTO usuario (empresa_id, nome, perfil, email, senha, status) VALUES
(NULL, 'Administrador da Plataforma', 'admin_plataforma', 'admin@vendacerta.com',
 '$2y$10$zRLr2hE/jmaHoxVCBqteA.6sSOfXmIXR80mt5PTZGGzPSqlqyrzpu', TRUE);

INSERT INTO empresa (razao_social, cnpj, telefone, email, endereco, cor_primaria, cor_secundaria) VALUES
('Loja Exemplo Moda Ltda', '11.222.333/0001-81', '(38) 3621-0000', 'contato@lojaexemplo.com',
 'Rua Principal, 100 - Centro, Januária', '#0284C7', '#0F172A');

SET @loja = LAST_INSERT_ID();

INSERT INTO usuario (empresa_id, nome, perfil, email, senha, status) VALUES
(@loja, 'Clebson Santos', 'administrador', 'clebson@lojaexemplo.com',
 '$2y$10$axQw7Z2RScqSJxC5TKo3seJcuMPj/OMfpVLA4KNbq3KNaPZvl8jg.', TRUE),
(@loja, 'Allana Vitória', 'vendedor', 'allana@lojaexemplo.com',
 '$2y$10$axQw7Z2RScqSJxC5TKo3seJcuMPj/OMfpVLA4KNbq3KNaPZvl8jg.', TRUE),
(@loja, 'Rafael Lima', 'vendedor', 'rafael@lojaexemplo.com',
 '$2y$10$axQw7Z2RScqSJxC5TKo3seJcuMPj/OMfpVLA4KNbq3KNaPZvl8jg.', FALSE);

-- Vendedores ligados aos usuários acima
INSERT INTO vendedor (empresa_id, usuario_id, nome, contato, status)
SELECT empresa_id, id, nome, '(38) 99999-0000', status
FROM usuario
WHERE empresa_id = @loja AND perfil = 'vendedor';
