# Anamnesis Template Management

## Purpose

Trainers create and maintain reusable anamnesis (intake questionnaire)
templates, each consisting of a set of questions. This capability covers
how templates and their questions are listed, displayed, and kept in sync
when a trainer creates or edits a template.
## Requirements
### Requirement: Template listings and detail views expose a questions count

The system SHALL include a `questionsCount` field in every
`AnamnesisTemplateResource` representation (list and detail views), so that
clients can display the number of questions belonging to a template without
requiring a separate request.

#### Scenario: List view reflects the true number of questions
- **WHEN** a trainer requests `GET /api/v1/anamnesis-templates`
- **THEN** each template in the `data` array SHALL include a `questionsCount`
  field
- **AND** the value SHALL equal the number of `AnamnesisQuestion` rows
  currently persisted for that template

#### Scenario: Detail view reflects the true number of questions
- **WHEN** a trainer requests `GET /api/v1/anamnesis-templates/{id}`
- **THEN** the response SHALL include a `questionsCount` field equal to the
  number of persisted questions for that template

#### Scenario: Create response reflects the true number of questions
- **WHEN** a trainer creates a template via
  `POST /api/v1/anamnesis-templates` including a `questions` array
- **THEN** the response SHALL include a `questionsCount` field equal to the
  number of questions that were actually persisted

---

### Requirement: Updating a template synchronizes its questions

The system SHALL allow a trainer to add, modify, and remove questions of an
existing anamnesis template via `PUT /api/v1/anamnesis-templates/{id}`,
using an optional `id` per question to distinguish existing questions from
new ones.

#### Scenario: New questions are created on update
- **WHEN** a trainer sends a `questions` array containing entries without an
  `id`
- **THEN** the system SHALL create a new `AnamnesisQuestion` for each such
  entry

#### Scenario: Existing questions are updated in place by id
- **WHEN** a trainer sends a `questions` array containing an entry with an
  `id` that belongs to the template being updated
- **THEN** the system SHALL update the existing `AnamnesisQuestion` row
  identified by that `id`
- **AND** SHALL NOT create a duplicate row

#### Scenario: Questions omitted from the payload are removed
- **WHEN** a trainer sends a `questions` array that omits the `id` of a
  question that currently exists on the template
- **AND** that question has no `AnamnesisAnswer` records
- **THEN** the system SHALL delete that question

#### Scenario: Questions with existing answers are protected from deletion
- **WHEN** a trainer sends a `questions` array that omits the `id` of a
  question that currently exists on the template
- **AND** that question has at least one `AnamnesisAnswer` record
- **THEN** the system SHALL NOT delete that question
- **AND** SHALL NOT delete its associated answers
- **AND** the question SHALL remain unchanged in the response

#### Scenario: A question id from a different template is rejected
- **WHEN** a trainer sends a `questions` array containing an `id` that
  belongs to a question of a different template
- **THEN** the system SHALL respond with HTTP 422
- **AND** SHALL NOT modify any question of either template

#### Scenario: Omitting the questions key leaves existing questions untouched
- **WHEN** a trainer sends an update request that does not include a
  `questions` key at all
- **THEN** the system SHALL leave all existing questions of the template
  unchanged

#### Scenario: Sending an empty questions array removes all unanswered questions
- **WHEN** a trainer sends an update request with `questions: []`
- **THEN** the system SHALL delete every existing question that has no
  `AnamnesisAnswer` records
- **AND** SHALL leave every question that has at least one `AnamnesisAnswer`
  record unchanged

---

### Requirement: Editing a template loads its full question set before display

The frontend SHALL load the full detail representation of a template
(including its `questions`) before opening the template editor, rather than
reusing the list-view representation of that template.

#### Scenario: Opening the editor for an existing template shows its actual questions
- **WHEN** a trainer clicks "Bearbeiten" for a template in the template list
- **THEN** the frontend SHALL fetch the template detail (including
  `questions`) via `GET /api/v1/anamnesis-templates/{id}`
- **AND** the editor SHALL display the questions returned by that request

#### Scenario: Opening the editor for a new template does not trigger a fetch
- **WHEN** a trainer clicks "Neue Vorlage"
- **THEN** the frontend SHALL open the editor with an empty form
- **AND** SHALL NOT perform a template detail fetch

### Requirement: Admins can access the anamnesis template API

The system SHALL allow authenticated users with role `admin` to call
`GET /api/v1/anamnesis-templates` (list), `GET
/api/v1/anamnesis-templates/{id}` (detail), and `GET
/api/v1/anamnesis-templates/{id}/questions`. Admins SHALL see all
templates regardless of owner, consistent with the existing row-level
filtering in the list endpoint (unchanged — admins already see all rows
once authorized).

#### Scenario: Admin lists all anamnesis templates
- **WHEN** an authenticated user with role `admin` sends `GET /api/v1/anamnesis-templates`
- **THEN** the system returns HTTP 200
- **AND** the response includes templates owned by any trainer as well as default templates

#### Scenario: Admin views any single anamnesis template
- **WHEN** an authenticated user with role `admin` sends `GET /api/v1/anamnesis-templates/{id}` for any existing template
- **THEN** the system returns HTTP 200

---

### Requirement: Only the owning trainer (or the admin who created it) may modify or delete a template

The system SHALL restrict `PUT /api/v1/anamnesis-templates/{id}` and
`DELETE /api/v1/anamnesis-templates/{id}` to the template's owner: for a
template with `trainer_id = null` (admin-created default template), only
an authenticated `admin` may modify or delete it; for a template with a
non-null `trainer_id`, only the authenticated `trainer` whose id matches
`trainer_id` may modify or delete it. A trainer to whom the template has
been shared (see `anamnesis-template-sharing`) SHALL NOT be able to
modify or delete it.

#### Scenario: Admin can update their own default template
- **GIVEN** a default template with `trainer_id = null`
- **WHEN** the authenticated `admin` who the system associates with default templates sends `PUT /api/v1/anamnesis-templates/{id}`
- **THEN** the system returns HTTP 200

#### Scenario: Admin cannot update a trainer-owned template
- **GIVEN** a template with a non-null `trainer_id`
- **WHEN** an authenticated user with role `admin` sends `PUT /api/v1/anamnesis-templates/{id}` for that template
- **THEN** the system returns HTTP 403

#### Scenario: Owning trainer can delete their own template
- **GIVEN** a template with `trainer_id` equal to the authenticated trainer's id
- **WHEN** that trainer sends `DELETE /api/v1/anamnesis-templates/{id}`
- **AND** the template has no responses
- **THEN** the system returns HTTP 204

#### Scenario: A trainer the template was shared with cannot delete it
- **GIVEN** a template owned by trainer A and shared with trainer B
- **WHEN** trainer B sends `DELETE /api/v1/anamnesis-templates/{id}`
- **THEN** the system returns HTTP 403

---

### Requirement: View access is restricted by ownership, default status, and sharing

The system SHALL restrict `GET /api/v1/anamnesis-templates/{id}` and `GET
/api/v1/anamnesis-templates/{id}/questions` to: any `admin`; any user for
a template with `is_default = true`; the owning `trainer`
(`trainer_id` matches); or a `trainer` the template has been shared with
(see `anamnesis-template-sharing`). All other combinations SHALL be
rejected with HTTP 403.

#### Scenario: A trainer cannot view another trainer's unshared private template
- **GIVEN** a template owned by trainer A with `is_default = false` and not shared with trainer B
- **WHEN** trainer B sends `GET /api/v1/anamnesis-templates/{id}` for that template
- **THEN** the system returns HTTP 403

#### Scenario: A customer cannot view a trainer's private template
- **GIVEN** a template owned by some trainer with `is_default = false`
- **WHEN** an authenticated user with role `customer` sends `GET /api/v1/anamnesis-templates/{id}` for that template
- **THEN** the system returns HTTP 403

#### Scenario: Any authenticated user can view a default template
- **GIVEN** a template with `is_default = true`
- **WHEN** any authenticated user sends `GET /api/v1/anamnesis-templates/{id}` for that template
- **THEN** the system returns HTTP 200

---

### Requirement: `is_default` is immutable after creation and server-derived, not client-controlled

The system SHALL derive `is_default` exclusively from the authenticated
caller's role at creation time: `true` when the creator is an `admin`,
`false` when the creator is a `trainer`. The system SHALL NOT accept an
`isDefault` field in the body of `POST /api/v1/anamnesis-templates` or
`PUT /api/v1/anamnesis-templates/{id}` as a means to set or change this
value.

#### Scenario: A trainer cannot set is_default to true on creation
- **WHEN** an authenticated trainer sends `POST /api/v1/anamnesis-templates` with `isDefault: true` in the body
- **THEN** the system returns HTTP 201
- **AND** the created template has `is_default = false`

#### Scenario: A trainer cannot change is_default via update
- **GIVEN** a template owned by the authenticated trainer with `is_default = false`
- **WHEN** that trainer sends `PUT /api/v1/anamnesis-templates/{id}` with `isDefault: true` in the body
- **THEN** the system returns HTTP 200
- **AND** the template's `is_default` remains `false`

#### Scenario: An admin's upload is always marked as default
- **WHEN** an authenticated admin sends `POST /api/v1/anamnesis-templates` (with or without an `isDefault` field in the body)
- **THEN** the created template has `trainer_id = null` and `is_default = true`

---

### Requirement: Trainers and admins may create templates

The system SHALL allow authenticated users with role `trainer` or `admin`
to call `POST /api/v1/anamnesis-templates`. Authenticated users with role
`customer` SHALL be rejected.

#### Scenario: Admin can create a template
- **WHEN** an authenticated user with role `admin` sends `POST /api/v1/anamnesis-templates` with valid data
- **THEN** the system returns HTTP 201

#### Scenario: Customer cannot create a template
- **WHEN** an authenticated user with role `customer` sends `POST /api/v1/anamnesis-templates`
- **THEN** the system returns HTTP 403

### Requirement: Question type is restricted to a fixed, supported set of values

The system SHALL accept only `text`, `textarea`, `select`, `checkbox`,
`radio`, and `file` as valid values for `questions.*.questionType` when
creating or updating an anamnesis template (`POST
/api/v1/anamnesis-templates`, `PUT /api/v1/anamnesis-templates/{id}`) or
importing one (`POST /api/v1/anamnesis-templates/import`, see
`anamnesis-template-json-import`). `multiselect` SHALL NOT be accepted:
it was never implemented end-to-end (no corresponding Model, frontend
editor, or fill-in-form support ever existed for it), and `checkbox`
already provides full multi-select-from-a-list behavior (array of
selected options, stored as a JSON array), so no replacement capability
is introduced alongside its removal.

#### Scenario: Creating a template with questionType "multiselect" is rejected
- **WHEN** an authenticated trainer sends `POST /api/v1/anamnesis-templates`
  with a question whose `questionType` is `multiselect`
- **THEN** the system returns HTTP 422
- **AND** the validation error is reported on `questions.0.questionType`
- **AND** no `AnamnesisTemplate` or `AnamnesisQuestion` record is created

#### Scenario: Updating a template with questionType "multiselect" is rejected
- **GIVEN** a template owned by the authenticated trainer
- **WHEN** that trainer sends `PUT /api/v1/anamnesis-templates/{id}` with
  a question whose `questionType` is `multiselect`
- **THEN** the system returns HTTP 422
- **AND** the validation error is reported on `questions.0.questionType`
- **AND** the template's existing questions remain unchanged

#### Scenario: Each of the supported question types remains accepted
- **WHEN** an authenticated trainer sends `POST /api/v1/anamnesis-templates`
  with a question whose `questionType` is one of `text`, `textarea`,
  `select`, `checkbox`, `radio`, or `file`
- **THEN** the system returns HTTP 201
- **AND** the created question's `question_type` matches the submitted value

