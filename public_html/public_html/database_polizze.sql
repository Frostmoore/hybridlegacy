-- ============================================================
-- MIGRAZIONE: Sistema Polizze
-- Eseguire una sola volta sul database r55nziaa_hybrid
-- ============================================================

-- 1. Aggiungi token_interno alla tabella agenzie_new
ALTER TABLE agenzie_new
    ADD COLUMN token_interno VARCHAR(64) DEFAULT NULL COMMENT 'Token privato per accesso API polizze';

-- 2. Genera token_interno per le agenzie già esistenti (32 char hex random)
UPDATE agenzie_new
SET token_interno = LOWER(CONCAT(
    LPAD(CONV(FLOOR(RAND() * 0xFFFFFF), 10, 16), 6, '0'),
    LPAD(CONV(FLOOR(RAND() * 0xFFFFFF), 10, 16), 6, '0'),
    LPAD(CONV(FLOOR(RAND() * 0xFFFFFF), 10, 16), 6, '0'),
    LPAD(CONV(FLOOR(RAND() * 0xFFFFFF), 10, 16), 6, '0')
))
WHERE token_interno IS NULL;

-- 3. Tabella polizze importate
CREATE TABLE IF NOT EXISTS polizze (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_agenzia      INT UNSIGNED NOT NULL,
    cf              VARCHAR(16)  NOT NULL         COMMENT 'Codice Fiscale contraente',
    contraente      VARCHAR(255) NOT NULL DEFAULT '',
    n_polizza       VARCHAR(100) NOT NULL DEFAULT '',
    compagnia       VARCHAR(255) NOT NULL DEFAULT '',
    ramo            VARCHAR(255) NOT NULL DEFAULT '',
    prodotto        VARCHAR(255) NOT NULL DEFAULT '',
    targa           VARCHAR(30)  NOT NULL DEFAULT '',
    frazionamento   VARCHAR(50)  NOT NULL DEFAULT '',
    data_decorrenza          VARCHAR(20) NOT NULL DEFAULT '',
    data_scadenza_titolo     VARCHAR(20) NOT NULL DEFAULT '',
    data_scadenza_contratto  VARCHAR(20) NOT NULL DEFAULT '',
    stato_polizza   VARCHAR(100) NOT NULL DEFAULT '',
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    -- Upsert key: una polizza è identificata da n_polizza + agenzia
    UNIQUE KEY uniq_polizza_agenzia (n_polizza(80), id_agenzia),
    INDEX idx_cf_agenzia (cf, id_agenzia)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Per verificare i token_interno generati:
-- SELECT id, nome_agenzia, token_interno FROM agenzie_new;
-- ============================================================
