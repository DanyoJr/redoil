-- ============================================================
--  ReOil – Script de Criação do Banco de Dados
--  Execute este script no phpMyAdmin do InfinityFree
-- ============================================================

CREATE DATABASE IF NOT EXISTS reoil
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE reoil;

-- ── Tabela de Clientes ──────────────────────────────────────
CREATE TABLE IF NOT EXISTS clientes (
    id          INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    nome        VARCHAR(120)    NOT NULL,
    cpf         VARCHAR(14)     NOT NULL UNIQUE,
    email       VARCHAR(120)    NOT NULL,
    telefone    VARCHAR(15)     NOT NULL,
    tipo        ENUM('residencial','comercial','industrial','condominio') NOT NULL,
    empresa     VARCHAR(120)    DEFAULT NULL,
    criado_em   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_email (email),
    INDEX idx_cpf   (cpf)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Tabela de Endereços ─────────────────────────────────────
CREATE TABLE IF NOT EXISTS enderecos (
    id          INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    cliente_id  INT UNSIGNED    NOT NULL,
    cep         VARCHAR(9)      NOT NULL,
    rua         VARCHAR(150)    NOT NULL,
    numero      VARCHAR(10)     NOT NULL,
    complemento VARCHAR(80)     DEFAULT NULL,
    bairro      VARCHAR(80)     NOT NULL,
    cidade      VARCHAR(80)     NOT NULL,
    PRIMARY KEY (id),
    FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Tabela de Solicitações de Coleta ───────────────────────
CREATE TABLE IF NOT EXISTS solicitacoes (
    id          INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    protocolo   VARCHAR(20)     NOT NULL UNIQUE,
    cliente_id  INT UNSIGNED    NOT NULL,
    endereco_id INT UNSIGNED    NOT NULL,
    quantidade  ENUM('menos2','2a5','5a10','10a20','mais20') NOT NULL,
    data_coleta DATE            NOT NULL,
    periodo     ENUM('manha','tarde','noite') DEFAULT NULL,
    observacoes TEXT            DEFAULT NULL,
    status      ENUM('pendente','confirmado','coletado','cancelado') NOT NULL DEFAULT 'pendente',
    criado_em   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    FOREIGN KEY (cliente_id)  REFERENCES clientes(id)  ON DELETE CASCADE,
    FOREIGN KEY (endereco_id) REFERENCES enderecos(id) ON DELETE CASCADE,
    INDEX idx_status    (status),
    INDEX idx_protocolo (protocolo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
