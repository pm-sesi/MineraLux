-- MineraLux: dados iniciais para desenvolvimento e demonstração.
-- Importe depois do schema.sql.
--
-- ATENÇÃO: as senhas e os tokens abaixo são de desenvolvimento.
-- Troque-os antes da demonstração final (veja o README).
--
-- Usuários de demonstração:
--   operador    / operador123     (visualiza, aciona, move torres e cadastra)
--   manutencao  / manutencao123   (visualiza, trata alertas e consulta histórico)

USE mineralux;

INSERT INTO usuarios (nome, usuario, senha_hash, perfil) VALUES
  ('Operador de Demonstração', 'operador',
   '$2y$10$6j/G2JP7lvgFDnm8.7177OoaVk65dCIHWX/JsRkhoSQJM3N9S1Zha', 'operador'),
  ('Equipe de Manutenção', 'manutencao',
   '$2y$10$xAtBfdzTYy37PuhKpw5iNOKc.pRJNjt.Jxun8hop4j3taW8oNxc7S', 'manutencao');

-- T01 é o protótipo físico (ESP32). T02 a T06 são torres simuladas.
-- Os tokens de T02 a T06 devem ser iguais aos de simulator/torres.php.
INSERT INTO luminarias (codigo, nome, origem, token, pos_x, pos_y) VALUES
  ('T01', 'Torre 01 (protótipo ESP32)', 'real',     'dev-token-T01-trocar-antes-da-banca', 250, 470),
  ('T02', 'Torre 02',                   'simulada', 'dev-token-T02-simulada',              420, 430),
  ('T03', 'Torre 03',                   'simulada', 'dev-token-T03-simulada',              560, 360),
  ('T04', 'Torre 04',                   'simulada', 'dev-token-T04-simulada',              700, 300),
  ('T05', 'Torre 05',                   'simulada', 'dev-token-T05-simulada',              850, 210),
  ('T06', 'Torre 06',                   'simulada', 'dev-token-T06-simulada',              440, 300);
