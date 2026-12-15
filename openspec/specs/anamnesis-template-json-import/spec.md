# anamnesis-template-json-import Specification

## Purpose
TBD - created by archiving change add-anamnesis-template-sharing-and-json-import. Update Purpose after archive.
## Requirements
### Requirement: Admins and trainers can import an anamnesis template from a JSON file

The system SHALL provide `POST /api/v1/anamnesis-templates/import`,
accepting a multipart upload with a `file` field containing a JSON
document in the same shape accepted by `POST
/api/v1/anamnesis-templates` (`name`, `description`, `questions[]` with
`questionText`/`questionType`/`options`/`isRequired`/`order`). The system
SHALL NOT persist the uploaded file to disk; only the parsed content is
stored, via the same `AnamnesisTemplate`/`AnamnesisQuestion` records as
the manual creation flow. `trainer_id` and `is_default` SHALL be derived
from the authenticated caller's role exactly as for
`POST /api/v1/anamnesis-templates` (see `anamnesis-template-management`):
`admin` → `trainer_id = null`, `is_default = true`; `trainer` →
`trainer_id = <caller id>`, `is_default = false`.

#### Scenario: Admin imports a valid template file
- **WHEN** an authenticated admin sends `POST /api/v1/anamnesis-templates/import` with a valid JSON file
- **THEN** the system returns HTTP 201
- **AND** the created template has `trainer_id = null` and `is_default = true`
- **AND** the template's questions match the `questions[]` array in the uploaded file

#### Scenario: Trainer imports a valid template file
- **WHEN** an authenticated trainer sends `POST /api/v1/anamnesis-templates/import` with a valid JSON file
- **THEN** the system returns HTTP 201
- **AND** the created template has `trainer_id` equal to the authenticated trainer's id and `is_default = false`

#### Scenario: Customer cannot import a template
- **WHEN** an authenticated user with role `customer` sends `POST /api/v1/anamnesis-templates/import`
- **THEN** the system returns HTTP 403

#### Scenario: No file is persisted to disk after an import
- **GIVEN** any successful or failed call to `POST /api/v1/anamnesis-templates/import`
- **WHEN** the request completes
- **THEN** no copy of the uploaded file exists on any storage disk used by the application

---

### Requirement: Invalid upload content is rejected with a descriptive error

The system SHALL reject a file that is not valid JSON, or that does not
match the required template schema (missing `name`, invalid
`questionType`, etc.), with HTTP 422 and a descriptive error message. The
system SHALL NOT use PHP 8.3+'s `json_validate()` (project's PHP 8.2
compatibility floor, see `anamnesis-template-json-import` design
constraints) and SHALL raise a dedicated exception type rather than a
generic `\Exception` for these failures.

#### Scenario: Syntactically invalid JSON is rejected
- **WHEN** an authenticated trainer sends `POST /api/v1/anamnesis-templates/import` with a file whose content is not valid JSON
- **THEN** the system returns HTTP 422
- **AND** no `AnamnesisTemplate` record is created

#### Scenario: Valid JSON with a missing required field is rejected
- **WHEN** an authenticated trainer sends `POST /api/v1/anamnesis-templates/import` with a file that is valid JSON but omits the required `name` field
- **THEN** the system returns HTTP 422
- **AND** no `AnamnesisTemplate` record is created

---

### Requirement: Upload size and question count are bounded

The system SHALL reject an uploaded file larger than 1024 KB (1 MB) with
HTTP 422. The system SHALL reject a template payload (via import or via
the existing manual `POST`/`PUT /api/v1/anamnesis-templates` endpoints)
containing more than 100 questions with HTTP 422.

#### Scenario: Oversized file is rejected
- **WHEN** an authenticated user sends `POST /api/v1/anamnesis-templates/import` with a file larger than 1024 KB
- **THEN** the system returns HTTP 422

#### Scenario: Import with more than 100 questions is rejected
- **WHEN** an authenticated user sends `POST /api/v1/anamnesis-templates/import` with a JSON file whose `questions` array contains more than 100 entries
- **THEN** the system returns HTTP 422

