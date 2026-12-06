# API: Anamnesefragebögen

Basis: `/api/v1/*` · Auth: `auth:sanctum` (Bearer-Token) · Rollen: `admin`, `trainer`, `customer`

Quelle: `app/Http/Controllers/AnamnesisTemplateController.php`,
`app/Http/Controllers/AnamnesisResponseController.php`,
`app/Policies/AnamnesisTemplatePolicy.php`, `app/Policies/AnamnesisResponsePolicy.php`,
`app/Http/Requests/*Anamnesis*Request.php`, `app/Http/Resources/Anamnesis*Resource.php`,
`routes/api.php`.

---

## 1. Anamnesis-Templates (`/api/v1/anamnesis-templates`)

Vorlagen mit Fragen, die ein Trainer für die Kundenaufnahme definiert.

### Berechtigungen (`AnamnesisTemplatePolicy`)

| Aktion | admin | trainer | customer |
|---|---|---|---|
| `viewAny` / `view` | ❌ | ✅ | ✅ |
| `create` | ❌ | ✅ | ❌ |
| `update` / `delete` | ❌ | ✅ (nur eigene, `trainer_id === user.id`) | ❌ |

> Admins haben explizit **keinen** Zugriff auf diese Ressource.

### `GET /anamnesis-templates`

Liste paginiert (`perPage`, Default 15), sortiert nach `name`.

**Sichtbarkeit je Rolle:**
- `trainer`: eigene Templates + alle `isDefault=true`
- `customer`: nur `isDefault=true`

**Query-Parameter:**

| Parameter | Typ | Beschreibung |
|---|---|---|
| `trainerId` | int | nur Admin — filtert nach Trainer (für Admin faktisch wirkungslos, da `viewAny` für Admin blockiert) |
| `isDefault` | bool | nur Standard-Templates |
| `search` | string | Namenssuche (case-insensitive `LIKE`, DB-portabel über `DatabaseHelper::caseInsensitiveLike()`) |
| `perPage` | int | Seitengröße |

### `POST /anamnesis-templates`

Erstellt Template + optional verschachtelte Fragen, in einer DB-Transaktion. `trainer_id` wird serverseitig aus dem eingeloggten User gesetzt (nicht im Body übergebbar).

**Body:**

```json
{
  "name": "string, required, max:255",
  "description": "string, nullable",
  "isDefault": "boolean",
  "questions": [
    {
      "questionText": "string, required",
      "questionType": "text|textarea|select|multiselect|checkbox|radio|file, required",
      "options": ["string", "..."],
      "isRequired": "boolean",
      "order": "integer, min:0"
    }
  ]
}
```

→ `201 Created`, Body: `AnamnesisTemplateResource` (mit geladenen `trainer`, `questions`)

### `GET /anamnesis-templates/{id}`

Lädt `trainer`, `questions`, `responses`. → `AnamnesisTemplateResource`

### `PUT/PATCH /anamnesis-templates/{id}`

Nur eigener Trainer. `questions` ist optional (`sometimes`); wenn mitgegeben, wird ein **Sync** durchgeführt:

- Frage mit `id` → Update
- Frage ohne `id` → Neu angelegt
- Vorhandene Frage, deren `id` **nicht** im Payload ist → gelöscht, **außer** sie hat bereits Antworten (`answers`-Relation) — die werden zum Schutz der Antwort-Historie behalten.
- Unbekannte `id` im Payload (gehört nicht zu diesem Template) → `422` mit `"One or more question ids do not belong to this template."`

**Body:** gleiche Felder wie `POST`, alle `sometimes`, plus `questions.*.id` (optional, integer).

### `DELETE /anamnesis-templates/{id}`

Nur eigener Trainer. Blockiert, falls bereits `responses` existieren:
→ `422 { "message": "Cannot delete template with existing responses." }`
Sonst → `204 No Content`

### `GET /anamnesis-templates/{id}/questions`

Fragen des Templates, sortiert nach `order`. → `AnamnesisQuestionResource`-Collection

---

## 2. Anamnesis-Responses (`/api/v1/anamnesis-responses`)

Ausgefüllte Fragebögen pro Hund.

### Berechtigungen (`AnamnesisResponsePolicy`)

| Aktion | admin | trainer | customer |
|---|---|---|---|
| `viewAny` | ❌ | ✅ | ✅ |
| `view` / `update` | ❌ | ✅ (alle) | ✅ (nur eigener Hund, `dog.customer_id === user.customer.id`) |
| `create` | ❌ | ✅ | ✅ |
| `delete` | ❌ | ❌ | ❌ |

> **Löschen ist für niemanden erlaubt** — bewusst, um die Audit-Trail-Integrität zu erhalten (siehe Kommentar im Code).

### `GET /anamnesis-responses`

Paginiert, sortiert nach `completed_at desc, created_at desc`.

**Query-Parameter:**

| Parameter | Beschreibung |
|---|---|
| `dogId` | nach Hund filtern |
| `templateId` | nach Template filtern |
| `completed` | `true`/`false` — nutzt Model-Scopes `completed()`/`incomplete()` |
| `customerId` | nach Kunde filtern (via Hund) |
| `perPage` | Seitengröße |

**Rollenfilter:** Trainer sieht Antworten der Hunde seiner zugewiesenen Kunden; Kunde sieht nur Antworten seiner eigenen Hunde (ohne `Customer`-Datensatz → leeres Ergebnis).

### `POST /anamnesis-responses`

Erstellt Response + Antworten in einer Transaktion. `completed_by` wird serverseitig aus dem eingeloggten User gesetzt.

**Body:**

```json
{
  "dogId": "integer, required, exists:dogs,id",
  "templateId": "integer, required, exists:anamnesis_templates,id",
  "answers": [
    { "questionId": "integer, required, exists:anamnesis_questions,id", "answerValue": "string, nullable" }
  ]
}
```

**Zusätzliche Validierung:** `withValidator` prüft, dass der aktuelle User `view`-Zugriff auf den referenzierten Hund hat (`$this->user()->can('view', $dog)`) — sonst Fehler auf `dogId`.

→ `201 Created`, Body: `AnamnesisResponseResource` (mit `dog`, `template`, `completedBy`, `answers.question`)

### `GET /anamnesis-responses/{id}`

Lädt `dog.customer`, `template.questions`, `completedBy`, `answers.question`. → `AnamnesisResponseResource`

### `PUT/PATCH /anamnesis-responses/{id}`

Aktualisiert **nur** Antworten, per `updateOrCreate` auf `question_id` (Upsert — bestehende Antwort zur Frage wird überschrieben, sonst neu angelegt). `dogId`/`templateId` können nicht geändert werden.

**Body:**

```json
{
  "answers": [
    { "questionId": "integer, required, exists:anamnesis_questions,id", "answerValue": "string, nullable" }
  ]
}
```

### `DELETE /anamnesis-responses/{id}`

Route existiert (`apiResource`), aber `AnamnesisResponsePolicy::delete()` gibt für **jede** Rolle `false` zurück → effektiv immer `403`.

### `POST /anamnesis-responses/{id}/complete`

Setzt `completed_at = now()`. Nutzt die `update`-Policy (Trainer: alle, Kunde: nur eigener Hund). → `AnamnesisResponseResource`

### `GET /anamnesis-responses/{id}/pdf`

Generiert PDF via `barryvdh/laravel-dompdf` aus `resources/views/pdf/anamnesis.blade.php` (A4, Portrait). Download-Dateiname: `anamnesis-{dogName}-{id}.pdf`.

⚠️ **Auffälligkeit:** `$this->authorize('view', $anamnesisResponse)` wird erst **nach** dem Laden der Relationen aufgerufen (Controller-Zeilen 201–208) — funktional unkritisch, da Laravel bei fehlgeschlagener Policy abbricht, bevor die PDF generiert wird, aber unüblich zur Konvention "authorize first".

---

## 3. Antwortformate (Resources)

**`AnamnesisTemplateResource`:**

```json
{
  "id": 1, "trainerId": 5, "name": "...", "description": "...", "isDefault": false,
  "createdAt": "ISO8601", "updatedAt": "ISO8601",
  "trainer": { "...UserResource..." },
  "questions": [ "...AnamnesisQuestionResource..." ],
  "questionsCount": 4,
  "responsesCount": 12
}
```

`questionsCount` kommt aus `withCount()` (Listing) oder aus der geladenen Relation (Show/Store); `responsesCount` nur wenn `responses` eager-geladen ist.

**`AnamnesisQuestionResource`:**

```json
{
  "id": 1, "templateId": 1, "questionText": "...", "questionType": "select",
  "options": ["Option A", "Option B"], "isRequired": true, "order": 0,
  "helpText": null, "createdAt": "ISO8601", "updatedAt": "ISO8601"
}
```

**`AnamnesisResponseResource`:**

```json
{
  "id": 1, "dogId": 3, "templateId": 1, "completedAt": "ISO8601|null", "completedBy": 5,
  "createdAt": "ISO8601", "updatedAt": "ISO8601",
  "dogName": "Bello", "customerName": "Max Mustermann", "templateName": "Standard-Anamnese",
  "dog": { "...DogResource..." },
  "template": { "...AnamnesisTemplateResource..." },
  "completedByUser": { "...UserResource..." },
  "answers": [ "...AnamnesisAnswerResource..." ]
}
```

**`AnamnesisAnswerResource`:**

```json
{
  "id": 1, "responseId": 1, "questionId": 2, "questionText": "...",
  "answerValue": "...", "createdAt": "ISO8601", "updatedAt": "ISO8601",
  "question": { "...AnamnesisQuestionResource..." }
}
```

---

## 4. Hinweise

- **DB-Portabilität (CLAUDE.md Abschnitt 4.2):** Die Namenssuche in `index()` nutzt `DatabaseHelper::caseInsensitiveLike()` statt rohem `ILIKE`/`LIKE`, um MySQL/Postgres-Kompatibilität zu wahren.
- Diese Datei beschreibt den Stand der Implementierung zum Zeitpunkt der Erstellung. Bei Änderungen an Controllern, Requests, Resources oder Policies bitte hier nachziehen.
