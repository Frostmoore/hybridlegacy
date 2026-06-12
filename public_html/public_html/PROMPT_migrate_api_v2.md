# Prompt: Migrazione chiamate API da v1 a v2

Copia e incolla questo prompt direttamente a Claude Opus con Claude Code, dalla root del progetto app.

---

## PROMPT DA INVIARE

```
Devi migrare tutte le chiamate HTTP verso hybridandgogsv.it dell'app dalla vecchia API v1 alla nuova API v2.

---

## Contesto

Il backend espone una nuova API v2 con:
- Base URL: `https://www.hybridandgogsv.it/res/api/v2/`
- Autenticazione JWT Bearer (header `Authorization: Bearer <token>`)
- Risposta sempre strutturata come `{"success": true, "data": {...}}` o `{"success": false, "error": "...", "code": "..."}`
- HTTP status semantici (401, 403, 404, 409, 422, 500 — non sempre 200)

La v1 usava:
- Base URL: `https://www.hybridandgogsv.it/res/api/v1/` (o path legacy come `/res/`)
- Nessuna auth JWT — solo parametri in chiaro nel body (id_agenzia, username, password, cf, token_interno, ecc.)
- Risposta con formato variabile (`result: "ok"/"error"`, `http_response_code: "1"`, `data: [...]`)
- Quasi sempre HTTP 200 anche in caso di errore

---

## Prima di modificare qualsiasi file

1. Esplora l'intera codebase e identifica tutti i file che contengono chiamate HTTP verso `hybridandgogsv.it` o verso gli endpoint `/res/api/` o simili.
2. Elenca ogni chiamata trovata con: file, riga, metodo HTTP, URL, parametri inviati, come viene letto il risultato.
3. Mostrami la lista prima di fare qualsiasi modifica e chiedi conferma.

---

## Mappa di migrazione endpoint

### Login
- **v1:** `POST /res/api/v1/login.php` — body: `{id_agenzia, username, password}`
- **v2:** `POST /res/api/v2/auth/login.php` — body: `{agency_id, username, password}`
- **Cambio risposta:** la v2 restituisce `data.token` (JWT) + `data.user` (profilo completo). Salva il token e usalo per tutte le chiamate successive come `Authorization: Bearer <token>`.

### Registrazione
- **v1:** `POST /res/api/v1/reg.php` — body con tutti i campi utente + `id_agenzia`
- **v2:** `POST /res/api/v2/auth/register.php` — body: `{agency_id, username, password, email, nome, cognome, cf, telefono, datadinascita, playerid, privacy1, privacy2, privacy3, privacy4}`
- **Cambio risposta:** `data.message` con testo conferma. Codici errore: `DUPLICATE_CF`, `DUPLICATE_USERNAME`, `DUPLICATE_EMAIL` (tutti HTTP 409).

### Reset password (forgot password)
- **v1:** chiamata legacy (cerca nell'app il path esatto)
- **v2:** `POST /res/api/v2/auth/forgot-password.php` — body: `{agency_id, cf}`
- **Cambio risposta:** sempre `data.message` generico (non rivela se il CF esiste).

### Profilo utente
- **v1:** chiamata con token legacy o ID utente in chiaro
- **v2:** `GET /res/api/v2/user/me.php` — header JWT obbligatorio, nessun parametro
- **Cambio risposta:** stesso oggetto `user` restituito dal login.

### Aggiorna profilo
- **v1:** `POST` con id_utente in chiaro
- **v2:** `PATCH /res/api/v2/user/me.php` — header JWT + body con solo i campi da modificare tra `{username, email, playerid}`

### Cambia password
- **v1:** chiamata con id_utente + vecchia password + nuova password
- **v2:** `PATCH /res/api/v2/user/password.php` — header JWT + body: `{old_password, new_password}`
- **Codice errore:** `INVALID_CREDENTIALS` (401) se old_password sbagliata.

### Aggiorna privacy
- **v1:** chiamata con id_utente + campo privacy
- **v2:** `PATCH /res/api/v2/user/privacy.php` — header JWT + body: `{privacy_id: "1"|"2"|"3"|"4", privacy_value: true|false}`
- **Cambio risposta:** `data.privacy_id` + `data.value` con timestamp.

### Notifiche utente
- **v1:** chiamata con username o id_utente
- **v2:** `GET /res/api/v2/notifications/index.php` — header JWT, nessun parametro
- **Cambio risposta:** array in `data`, ciascuna notifica ha `letta: true/false`.

### Notifiche generali (pubblica, no auth)
- **v1:** chiamata con `id_agenzia`
- **v2:** `GET /res/api/v2/notifications/general.php?agency_id=X` — nessuna auth
- **Cambio risposta:** array in `data` con `{id, titolo, testo, link, immagine, scadenza}`.

### Singola notifica
- **v2:** `GET /res/api/v2/notifications/single.php?id=X` — header JWT

### Segna notifica come letta
- **v1:** chiamata con id_notifica + username
- **v2:** `POST /res/api/v2/notifications/read.php` — header JWT + body: `{id: 10}`

### Config agenzia (pubblica, no auth)
- **v1:** chiamata con `id_agenzia` + `token_agenzia`
- **v2:** `GET /res/api/v2/agency.php?id=X&token=TOKEN_AGENZIA`
- **Cambio risposta:** oggetto in `data` con tutti i campi agenzia.

### Denuncia sinistro
- **v1:** `POST /res/api/v1/sinistro.php` — multipart con `id_agenzia` + campi in chiaro
- **v2:** `POST /res/api/v2/claims/sinistro.php` — multipart con header JWT + campo `data` (JSON stringificato) + allegati come campi separati
- **Struttura data:**
  - Option 1 (auto + CAI): `{option:1, nome, cognome, email, telefono, indirizzo, dataSinistro, descrizione, privacy}` + allegati `fotoCAI`, `fronteDoc`, `retroDoc`
  - Option 2 (auto senza CAI): `{option:2, dataOraIncidente, luogoIncidente, feriti, testimoni, descrizione, privacy, contraente:{...}, veicoloA:{...}, veicoloB:{...}, conducente:{...}, circostanze:{...}}` + allegati `fronteDoc`, `retroDoc`
  - Option 3 (non auto): `{option:3, nome, cognome, email, telefono, indirizzo, dataSinistro, descrizione, privacy}` + allegati `documentazione`, `fronteDoc`, `retroDoc`
- **Cambio risposta:** `data.message` + `data.id` con HTTP 201.

### Richiesta preventivo
- **v1:** `POST /res/api/v1/preventivo.php` — multipart con `id_agenzia`
- **v2:** `POST /res/api/v2/claims/preventivo.php` — multipart con header JWT + campo `data` (JSON: `{nome, cognome, email, telefono, indirizzo, descrizione, privacy}`) + allegati opzionali `documentazione`, `fronteDoc`, `retroDoc`

### Caricamento documento
- **v1:** `POST /res/api/v1/documento.php` o simile
- **v2:** `POST /res/api/v2/claims/documento.php` — multipart con header JWT + campo `data` (JSON: `{nome, cognome, email, telefono, indirizzo, descrizione, privacy}`) + allegato `documentazione`

### Polizze utente
- **v1:** `POST /res/api/v1/polizze.php` — body: `{cf, id_agenzia, token_interno}` (no auth)
- **v2:** `GET /res/api/v2/polizze/index.php` — solo header JWT, nessun parametro (il CF viene letto dal profilo in automatico)
- **Cambio risposta v2:** `data.cf` + `data.count` + `data.polizze` (array).

---

## Gestione del token JWT

- Dopo il login, salva `data.token` nello storage persistente dell'app (es. SecureStorage, SharedPreferences, Keychain).
- Aggiungi il token a tutte le chiamate autenticate: `Authorization: Bearer <token_salvato>`
- Se una chiamata restituisce HTTP 401 con `code: "UNAUTHORIZED"`, il token è scaduto → porta l'utente alla schermata di login.
- Il token dura 30 giorni (`expires_in: 2592000`).

---

## Gestione errori v2

La v2 usa HTTP status semantici. Adatta la logica di error handling:

| HTTP | code | Cosa fare |
|------|------|-----------|
| 401 | `UNAUTHORIZED` | Logout + redirect login |
| 401 | `INVALID_CREDENTIALS` | Mostra "credenziali errate" |
| 403 | `ACCOUNT_INACTIVE` | Mostra "account non attivato" |
| 409 | `DUPLICATE_CF/USERNAME/EMAIL` | Mostra il messaggio `error` all'utente |
| 422 | `VALIDATION_ERROR` | Mostra errore di validazione |
| 404 | `NOT_FOUND` | Gestisci risorsa non trovata |
| 500 | qualsiasi | Mostra errore generico |

Leggi sempre il campo `error` per il messaggio leggibile e `code` per la logica programmatica.

---

## Criteri di implementazione

1. **Non duplicare la logica:** se l'app ha un layer HTTP centralizzato (service, repository, interceptor), modifica quello — non chiamata per chiamata.
2. **Token storage:** usa il metodo già usato nell'app per salvare credenziali/token. Non introdurre nuove dipendenze.
3. **Multipart + JSON:** per le chiamate `claims/*`, il payload JSON va serializzato in stringa e messo nel campo form `data`. Gli allegati sono campi separati. Se l'app già costruisce multipart, adatta la struttura.
4. **Rimuovi i parametri v1 obsoleti** dalle chiamate: `id_agenzia` nel body delle claims (ora viene dal JWT), `username` nelle notifiche, `cf` nelle polizze.
5. **Non modificare la UI**, solo il layer di chiamate API e parsing delle risposte.
6. **Mantieni compatibilità** per le chiamate v1 ancora attive se esistono endpoint non ancora migrati (es. polizze v1 in uso da sistemi esterni).

---

## Note finali

- Il file `API_V2.md` nella root del backend contiene la documentazione completa di riferimento.
- La base URL v2 è: `https://www.hybridandgogsv.it/res/api/v2/`
- Tutti i path v2 sono relativi a questa base URL.
- Tutti gli endpoint v2 richiedono `Content-Type: application/json` (o `multipart/form-data` solo per claims).
```
