## MODIFIED Requirements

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
