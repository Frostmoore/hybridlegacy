# API v2 — Documentazione Integrazione

**Base URL:** `https://www.hybridandgogsv.it/res/api/v2/`

---

## Panoramica

- Tutte le richieste e risposte usano **JSON**
- Le richieste con allegati usano **multipart/form-data** (il payload JSON va nel campo `data`)
- L'autenticazione usa **Bearer JWT** nell'header `Authorization`
- Tutti gli endpoint restituiscono sempre il wrapper:

```json
// Successo
{ "success": true, "data": { ... } }

// Errore
{ "success": false, "error": "Messaggio leggibile", "code": "CODICE_ERRORE" }
```

### HTTP Status Codes

| Codice | Significato |
|--------|-------------|
| 200 | OK |
| 201 | Creato con successo |
| 400 | Richiesta malformata |
| 401 | Non autenticato (token mancante/scaduto/invalido) |
| 403 | Accesso negato (account non attivo) |
| 404 | Risorsa non trovata |
| 405 | Metodo HTTP non consentito |
| 409 | Conflitto (es. username già esistente) |
| 422 | Errore di validazione input |
| 500 | Errore interno del server |

---

## Setup iniziale

Nel file `.env` della root del progetto, imposta un JWT secret sicuro:

```
JWT_SECRET=una_stringa_casuale_lunga_almeno_64_caratteri
JWT_EXPIRY=2592000   # 30 giorni in secondi
```

---

## Autenticazione

### Login
```
POST /auth/login.php
Content-Type: application/json
```

**Request body:**
```json
{
  "agency_id": "5",
  "username": "mario.rossi",
  "password": "MyP@ssw0rd!"
}
```
> `username` accetta username, email o codice fiscale (case-insensitive).

**Response 200:**
```json
{
  "success": true,
  "data": {
    "token": "eyJ...",
    "expires_in": 2592000,
    "user": {
      "id": "42",
      "username": "mario.rossi",
      "email": "mario@email.it",
      "nome": "Mario",
      "cognome": "Rossi",
      "cf": "RSSMRA...",
      "datadinascita": "1990-01-01",
      "agenziaid": "5",
      "playerid": "abc123",
      "privacy1": "1|2026-01-01 10:00:00",
      "privacy2": "1|2026-01-01 10:00:00",
      "privacy3": "0|2026-01-01 10:00:00",
      "privacy4": "0|2026-01-01 10:00:00",
      "active": "1",
      "firstlogin": "2026-01-01 10:00:00",
      "lastlogin": "2026-04-17 12:00:00",
      "codiceagenzia": ""
    }
  }
}
```

**Codici errore:**
- `INVALID_CREDENTIALS` (401) — username o password errati
- `ACCOUNT_INACTIVE` (403) — account non ancora attivato

---

### Registrazione
```
POST /auth/register.php
Content-Type: application/json
```

**Request body:**
```json
{
  "agency_id": "5",
  "username": "mario.rossi",
  "password": "MyP@ssw0rd!",
  "email": "mario@email.it",
  "nome": "Mario",
  "cognome": "Rossi",
  "cf": "RSSMRA80A01H501Z",
  "telefono": "3391234567",
  "datadinascita": "1980-01-01",
  "playerid": "onesignal-player-id",
  "privacy1": "1",
  "privacy2": "1",
  "privacy3": "0",
  "privacy4": "0"
}
```

**Response 201:**
```json
{
  "success": true,
  "data": { "message": "Registrazione completata. Controlla la tua email per attivare l'account." }
}
```

**Codici errore:**
- `DUPLICATE_CF` (409) — codice fiscale già registrato per questa agenzia
- `DUPLICATE_USERNAME` (409) — username già in uso
- `DUPLICATE_EMAIL` (409) — email già registrata

---

### Reset password (forgot password)
```
POST /auth/forgot-password.php
Content-Type: application/json
```

**Request body:**
```json
{
  "agency_id": "5",
  "cf": "RSSMRA80A01H501Z"
}
```

**Response 200:**
```json
{
  "success": true,
  "data": { "message": "Se il codice fiscale è registrato, riceverai una email con le istruzioni." }
}
```
> La risposta è sempre la stessa per non rivelare se il CF esiste nel sistema.

---

## Endpoints autenticati

Tutti richiedono l'header:
```
Authorization: Bearer <token>
```

---

## Utente

### Profilo utente
```
GET /user/me.php
Authorization: Bearer <token>
```

**Response 200:** stesso oggetto `user` restituito dal login.

---

### Aggiorna profilo
```
PATCH /user/me.php
Authorization: Bearer <token>
Content-Type: application/json
```

**Request body** (tutti i campi sono opzionali, invia solo quelli da modificare):
```json
{
  "username": "nuovo.username",
  "email": "nuova@email.it",
  "playerid": "nuovo-player-id"
}
```

**Response 200:**
```json
{ "success": true, "data": { "message": "Profilo aggiornato." } }
```

---

### Cambia password
```
PATCH /user/password.php
Authorization: Bearer <token>
Content-Type: application/json
```

**Request body:**
```json
{
  "old_password": "VecchiaPassword!1",
  "new_password": "NuovaPassword!2"
}
```

**Response 200:**
```json
{ "success": true, "data": { "message": "Password aggiornata con successo." } }
```

**Codici errore:**
- `INVALID_CREDENTIALS` (401) — password attuale non corretta

---

### Aggiorna consenso privacy
```
PATCH /user/privacy.php
Authorization: Bearer <token>
Content-Type: application/json
```

**Request body:**
```json
{
  "privacy_id": "2",
  "privacy_value": true
}
```
> `privacy_id`: `"1"` liberatoria, `"2"` informazione, `"3"` comunicazione a terzi, `"4"` profilazione.
> `privacy_value`: `true` = consenso dato, `false` = consenso negato.

**Response 200:**
```json
{
  "success": true,
  "data": { "message": "Privacy aggiornata.", "privacy_id": "2", "value": "1|2026-04-17 12:00:00" }
}
```

---

## Notifiche

### Lista notifiche dell'utente
```
GET /notifications/index.php
Authorization: Bearer <token>
```

**Response 200:**
```json
{
  "success": true,
  "data": [
    {
      "id": "10",
      "titolo": "Avviso importante",
      "testo": "Testo della notifica",
      "link": "https://...",
      "immagine": "https://...",
      "dataora": "2026-04-17 10:00:00",
      "letta": false
    }
  ]
}
```

---

### Notifiche generali dell'agenzia (pubblica, no auth)
```
GET /notifications/general.php?agency_id=5
```

**Response 200:**
```json
{
  "success": true,
  "data": [
    {
      "id": "3",
      "titolo": "Promozione estate",
      "testo": "...",
      "link": "",
      "immagine": "",
      "scadenza": "2026-12-31"
    }
  ]
}
```

---

### Singola notifica
```
GET /notifications/single.php?id=10
Authorization: Bearer <token>
```

**Response 200:**
```json
{
  "success": true,
  "data": {
    "id": "10",
    "titolo": "...",
    "testo": "...",
    "link": "",
    "immagine": "",
    "dataora": "2026-04-17 10:00:00",
    "letta": false
  }
}
```

---

### Segna notifica come letta
```
POST /notifications/read.php
Authorization: Bearer <token>
Content-Type: application/json
```

**Request body:**
```json
{ "id": 10 }
```

**Response 200:**
```json
{ "success": true, "data": { "id": 10, "letta": true } }
```

---

## Agenzia (pubblica, no auth)

```
GET /agency.php?id=5&token=TOKEN_AGENZIA
```

**Response 200:**
```json
{
  "success": true,
  "data": {
    "nome_app": "App Rossi Assicurazioni",
    "nome_agenzia": "Rossi Assicurazioni",
    "logo_agenzia": "img/5/logo_agenzia.png",
    "colori": "...",
    "os_app_id": "...",
    "os_api_key": "...",
    "..."  : "..."
  }
}
```

---

## Claims (richieste)

Tutti gli endpoint claims usano **multipart/form-data**:
- Il payload JSON va nel campo `data` (stringa JSON)
- I file allegati vanno come campi separati

---

### Denuncia Sinistro
```
POST /claims/sinistro.php
Authorization: Bearer <token>
Content-Type: multipart/form-data
```

**Option 1 — Auto con CAI compilato:**
```
data = {
  "option": 1,
  "nome": "Mario",
  "cognome": "Rossi",
  "email": "mario@email.it",
  "telefono": "3391234567",
  "indirizzo": "Via Roma 1",
  "dataSinistro": "2026-04-10",
  "descrizione": "Descrizione dell'incidente",
  "privacy": "1"
}
Allegati:
  fotoCAI     → file (foto/PDF del CAI)
  fronteDoc   → file (fronte documento identità)
  retroDoc    → file (retro documento identità)
```

**Option 2 — Auto senza CAI:**
```
data = {
  "option": 2,
  "dataOraIncidente": "2026-04-10 15:30",
  "luogoIncidente": "Via Roma 1, Milano",
  "feriti": "no",
  "testimoni": "",
  "descrizione": "...",
  "privacy": "1",
  "contraente": {
    "nome": "Mario", "cognome": "Rossi",
    "codiceFiscale": "RSSMRA...", "email": "mario@email.it",
    "telefono": "...", "indirizzo": "...", "cap": "...", "stato": "IT"
  },
  "veicoloA": { "targaTelaio": "AB123CD", "marca": "Fiat Panda", "statoImmatricolazione": "IT" },
  "veicoloB": { "targaTelaio": "EF456GH", "marcaModello": "" },
  "conducente": {
    "nome": "Mario", "cognome": "Rossi", "codiceFiscale": "...",
    "dataNascita": "1980-01-01", "indirizzo": "...", "cap": "...",
    "telefono": "...", "numeroPatente": "...", "categoriaPatente": "B", "validitaPatente": "2030-01-01"
  },
  "circostanze": {
    "fermataA": false, "fermataB": false,
    "tamponamentoA": true, "tamponamentoB": false
    // ... tutti i flag circostanze
  }
}
Allegati:
  fronteDoc   → file
  retroDoc    → file
```

**Option 3 — Non auto:**
```
data = {
  "option": 3,
  "nome": "Mario",
  "cognome": "Rossi",
  "email": "mario@email.it",
  "telefono": "...",
  "indirizzo": "...",
  "dataSinistro": "2026-04-10",
  "descrizione": "...",
  "privacy": "1"
}
Allegati:
  documentazione → file
  fronteDoc      → file
  retroDoc       → file
```

**Response 201:**
```json
{ "success": true, "data": { "message": "Denuncia inviata con successo.", "id": 123 } }
```

---

### Richiesta Preventivo
```
POST /claims/preventivo.php
Authorization: Bearer <token>
Content-Type: multipart/form-data
```

```
data = {
  "nome": "Mario",
  "cognome": "Rossi",
  "email": "mario@email.it",
  "telefono": "3391234567",
  "indirizzo": "Via Roma 1",
  "descrizione": "Vorrei un preventivo per...",
  "privacy": "1"
}
Allegati:
  documentazione → file (opzionale)
  fronteDoc      → file (opzionale)
  retroDoc       → file (opzionale)
```

**Response 201:**
```json
{ "success": true, "data": { "message": "Richiesta preventivo inviata con successo." } }
```

---

### Caricamento Documento
```
POST /claims/documento.php
Authorization: Bearer <token>
Content-Type: multipart/form-data
```

```
data = {
  "nome": "Mario",
  "cognome": "Rossi",
  "email": "mario@email.it",
  "telefono": "3391234567",
  "indirizzo": "Via Roma 1",
  "descrizione": "Documento richiesto dall'operatore",
  "privacy": "1"
}
Allegati:
  documentazione → file
```

**Response 201:**
```json
{ "success": true, "data": { "message": "Documento inviato con successo." } }
```

---

## Polizze

> Il sistema polizze si basa su dati importati tramite CSV/XLSX tramite la pagina `/import_polizze.php`.
> Ogni agenzia ha un `token_interno` univoco (visibile nella pagina di import).

---

### v2 — Polizze dell'utente autenticato
```
GET /polizze/index.php
Authorization: Bearer <token>
```

Il CF viene letto automaticamente dal profilo dell'utente. Non serve passarlo nel payload.

**Response 200:**
```json
{
  "success": true,
  "data": {
    "cf": "RSSMRA80A01H501Z",
    "count": 3,
    "polizze": [
      {
        "n_polizza": "A12345678",
        "contraente": "ROSSI MARIO",
        "compagnia": "Generali",
        "ramo": "Auto",
        "prodotto": "RCA",
        "targa": "AB123CD",
        "frazionamento": "Annuale",
        "data_decorrenza": "01/01/2026",
        "data_scadenza_titolo": "31/12/2026",
        "data_scadenza_contratto": "01/01/2027",
        "stato_polizza": "Attiva"
      }
    ]
  }
}
```

**Codici errore:**
- `NOT_FOUND` (404) — utente senza CF registrato
- `NOT_CONFIGURED` (403) — l'agenzia non ha ancora un `token_interno` configurato

---

### v1 — Polizze per CF + token_interno
```
POST /res/api/v1/polizze.php
Content-Type: application/json
```

**Request body:**
```json
{
  "cf": "RSSMRA80A01H501Z",
  "id_agenzia": "5",
  "token_interno": "a3f9b2c1d4e5f6a7b8c9d0e1f2a3b4c5"
}
```

**Response 200:**
```json
{
  "result": "ok",
  "http_response_code": "1",
  "cf": "RSSMRA80A01H501Z",
  "id_agenzia": 5,
  "data": [
    {
      "n_polizza": "A12345678",
      "contraente": "ROSSI MARIO",
      "compagnia": "Generali",
      "ramo": "Auto",
      "prodotto": "RCA",
      "targa": "AB123CD",
      "frazionamento": "Annuale",
      "data_decorrenza": "01/01/2026",
      "data_scadenza_titolo": "31/12/2026",
      "data_scadenza_contratto": "01/01/2027",
      "stato_polizza": "Attiva"
    }
  ]
}
```

**Codici errore:**
- `400` — parametri mancanti
- `401` — token_interno non valido

---

## Pagina Import Polizze

**URL:** `https://www.hybridandgogsv.it/import_polizze.php`

**Autenticazione:** password da `.env` (`IMPORT_PASSWORD`)

**Funzionalità:**
- Mostra i `token_interno` di tutte le agenzie
- Upload CSV (separatore `,` o `;` rilevato automaticamente) o XLSX
- Mappatura automatica degli header (case-insensitive, ignora spazi e punteggiatura)
- Modalità **Upsert** (aggiorna esistenti + inserisce nuovi) o **Sostituisci** (cancella e reimporta)
- Batch da 500 righe per performance su file grandi

**Colonne attese nel file** (la prima riga deve essere l'intestazione):

| Colonna | Nomi accettati | Obbligatoria |
|---------|---------------|:---:|
| CF | `CF`, `CODICE FISCALE`, `COD.FISCALE` | ✓ |
| CONTRAENTE | `CONTRAENTE`, `NOMINATIVO` | |
| N.POLIZZA | `N.POLIZZA`, `NUMERO POLIZZA`, `POLIZZA` | ✓ |
| COMPAGNIA | `COMPAGNIA`, `IMPRESA` | |
| RAMO | `RAMO` | |
| PRODOTTO | `PRODOTTO` | |
| TARGA | `TARGA` | |
| FRAZIONAMENTO | `FRAZIONAMENTO` | |
| DATA DECORRENZA | `DATA DECORRENZA`, `DECORRENZA`, `DATA EFFETTO` | |
| DATA SCADENZA TITOLO | `DATA SCADENZA TITOLO`, `SCADENZA TITOLO` | |
| DATA SCADENZA CONTRATTO | `DATA SCADENZA CONTRATTO`, `SCADENZA` | |
| STATO POLIZZA | `STATO POLIZZA`, `STATO` | |

> Le date in formato seriale Excel (numero intero) nelle colonne "DATA" vengono convertite automaticamente in `dd/mm/yyyy`.

---

## Setup DB necessario

Prima di usare il sistema polizze, eseguire `database_polizze.sql` sul DB:

```sql
-- 1. Aggiunge token_interno alla tabella agenzie_new
-- 2. Genera token casuale per le agenzie esistenti
-- 3. Crea la tabella polizze con indice su (cf, id_agenzia)
```

---

## Codici di errore

| Code | Descrizione |
|------|-------------|
| `UNAUTHORIZED` | Token JWT mancante, invalido o scaduto |
| `INVALID_CREDENTIALS` | Username/password errati, o vecchia password errata |
| `ACCOUNT_INACTIVE` | Account registrato ma non ancora attivato via email |
| `VALIDATION_ERROR` | Parametri obbligatori mancanti o non validi |
| `DUPLICATE_CF` | Codice fiscale già registrato per questa agenzia |
| `DUPLICATE_USERNAME` | Username già in uso |
| `DUPLICATE_EMAIL` | Email già registrata |
| `NOT_FOUND` | Risorsa non trovata |
| `METHOD_NOT_ALLOWED` | Metodo HTTP non supportato dall'endpoint |
| `ZIP_ERROR` | Errore nella creazione dell'archivio allegati |
| `MAIL_ERROR` | Errore nell'invio dell'email (solo su forgot-password, è bloccante) |
| `ERROR` | Errore generico |

---

## Differenze v1 → v2

| Aspetto | v1 | v2 |
|---------|----|----|
| Autenticazione | Nessuna (o agency token in chiaro) | JWT Bearer token con scadenza |
| Input format | Misto (JSON body, `$_POST`, GET params) | Sempre JSON body (o `POST[data]` per multipart) |
| Query DB | `SELECT *` su tutta la tabella + loop PHP | `WHERE` indicizzato, query mirate |
| HTTP status | Quasi sempre 200 | Codici semantici (200, 201, 401, 404…) |
| Response format | Varia per endpoint | Sempre `{"success": bool, "data"/"error": …}` |
| agency_id nelle claims | Richiesto nel payload | Letto dal JWT (nessun parametro extra) |
| Race condition registrazione | `MAX(id)+1` senza lock | `SELECT MAX(id) FOR UPDATE` in transaction |
| Errori PHP visibili | Possibile su alcuni endpoint | Sempre soppressi |
