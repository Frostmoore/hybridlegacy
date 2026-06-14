-- ─────────────────────────────────────────────────────────────────────────────
--  Fase 12 (sync v1→v2) — colonna versione_app sul DB LEGACY (r55nziaa_hybrid)
--
--  Da eseguire UNA VOLTA sul vecchio server PRIMA di deployare le modifiche PHP
--  (updateagenzia.php scrive questa colonna; senza, l'UPDATE fallirebbe).
--
--  Rispecchia la colonna omonima già presente sul nuovo server (agenzie_new):
--  governa la sync vecchio→nuovo. Default 'v1' → comportamento invariato per
--  tutte le agenzie esistenti (nessun impatto sulle app v1).
-- ─────────────────────────────────────────────────────────────────────────────

ALTER TABLE `agenzie_new`
    ADD COLUMN IF NOT EXISTS `versione_app` VARCHAR(8) NOT NULL DEFAULT 'v1' AFTER `os_api_key`;
