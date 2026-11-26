-- MineraLux: estrutura do banco de dados (MySQL 5.7+ ou MariaDB 10.3+)
--
-- Como usar:
--   1. No phpMyAdmin, abra a aba "Importar" e envie primeiro este arquivo
--      (schema.sql) e depois o seed.sql; ou
--   2. No terminal: mysql -u root < database/schema.sql
--                   mysql -u root < database/seed.sql
--
-- O script cria o banco "mineralux". Pode ser importado de novo sem apagar dados.

CREATE DATABASE IF NOT EXISTS mineralux
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE mineralux;

-- Usuários do sistema. perfil: 'operador' ou 'manutencao'.
CREATE TABLE IF NOT EXISTS usuarios (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(100) NOT NULL,
  usuario VARCHAR(50) NOT NULL UNIQUE,
  senha_hash VARCHAR(255) NOT NULL,
  perfil VARCHAR(20) NOT NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Torres de iluminação (entidades móveis). origem: 'real' (ESP32) ou 'simulada'.
-- pos_x e pos_y são coordenadas do mapa (0 a 1000 e 0 a 600).
CREATE TABLE IF NOT EXISTS luminarias (
  id INT AUTO_INCREMENT PRIMARY KEY,
  codigo VARCHAR(20) NOT NULL UNIQUE,
  nome VARCHAR(100) NOT NULL,
  origem VARCHAR(10) NOT NULL DEFAULT 'simulada',
  token VARCHAR(64) NOT NULL UNIQUE,
  pos_x INT NOT NULL DEFAULT 500,
  pos_y INT NOT NULL DEFAULT 300,
  ativa TINYINT(1) NOT NULL DEFAULT 1,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Histórico de leituras. luminosidade é um valor relativo de 0 a 100 (%).
-- bateria, consumo_w e alimentacao são simulados no protótipo.
CREATE TABLE IF NOT EXISTS leituras (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  luminaria_id INT NOT NULL,
  data_hora DATETIME NOT NULL,
  bateria DECIMAL(6,2) NULL,
  temperatura DECIMAL(6,2) NULL,
  umidade DECIMAL(6,2) NULL,
  luminosidade DECIMAL(6,2) NULL,
  consumo_w DECIMAL(8,2) NULL,
  alimentacao VARCHAR(10) NULL,
  FOREIGN KEY (luminaria_id) REFERENCES luminarias(id),
  INDEX idx_leituras_lum_data (luminaria_id, data_hora),
  INDEX idx_leituras_lum_id (luminaria_id, id)
) ENGINE=InnoDB;

-- Alertas. nivel: 'atencao' ou 'critico'.
-- status: 'aberto', 'tratado' (a manutenção já cuidou) ou 'resolvido' (a condição acabou).
CREATE TABLE IF NOT EXISTS alertas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  luminaria_id INT NOT NULL,
  tipo VARCHAR(30) NOT NULL,
  nivel VARCHAR(10) NOT NULL,
  mensagem VARCHAR(255) NOT NULL,
  criado_em DATETIME NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'aberto',
  tratado_por INT NULL,
  tratado_em DATETIME NULL,
  resolvido_em DATETIME NULL,
  FOREIGN KEY (luminaria_id) REFERENCES luminarias(id),
  FOREIGN KEY (tratado_por) REFERENCES usuarios(id),
  INDEX idx_alertas_lum_status (luminaria_id, status),
  INDEX idx_alertas_status_data (status, criado_em)
) ENGINE=InnoDB;

-- Fila de comandos remotos. acao: 'ligar', 'desligar' ou 'dimerizar' (valor de 0 a 100).
-- entregue_em fica vazio até a placa buscar o comando.
CREATE TABLE IF NOT EXISTS comandos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  luminaria_id INT NOT NULL,
  acao VARCHAR(12) NOT NULL,
  valor INT NULL,
  criado_por INT NOT NULL,
  criado_em DATETIME NOT NULL,
  entregue_em DATETIME NULL,
  FOREIGN KEY (luminaria_id) REFERENCES luminarias(id),
  FOREIGN KEY (criado_por) REFERENCES usuarios(id),
  INDEX idx_comandos_lum_entrega (luminaria_id, entregue_em)
) ENGINE=InnoDB;

-- Histórico de deslocamento das torres no mapa.
CREATE TABLE IF NOT EXISTS posicoes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  luminaria_id INT NOT NULL,
  pos_x INT NOT NULL,
  pos_y INT NOT NULL,
  alterado_em DATETIME NOT NULL,
  alterado_por INT NULL,
  FOREIGN KEY (luminaria_id) REFERENCES luminarias(id),
  FOREIGN KEY (alterado_por) REFERENCES usuarios(id),
  INDEX idx_posicoes_lum (luminaria_id, alterado_em)
) ENGINE=InnoDB;
