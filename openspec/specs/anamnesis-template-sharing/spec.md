# anamnesis-template-sharing Specification

## Purpose
TBD - created by archiving change add-anamnesis-template-sharing-and-json-import. Update Purpose after archive.
## Requirements
### Requirement: A trainer can share their own template with selected other trainers

The system SHALL provide `PUT
/api/v1/anamnesis-templates/{anamnesisTemplate}/shares`, accepting a body
`{ trainerIds: number[] }`, which replaces the complete set of trainers
the template is currently shared with (targeted sharing, not a global
"visible to all trainers" toggle). Only the template's owner (the
authenticated trainer whose id matches `trainer_id`, or the admin who
created a default template) may call this endpoint. Every id in
`trainerIds` SHALL belong to an existing user with role `trainer`.

#### Scenario: Owner shares a template with selected trainers
- **GIVEN** a template owned by the authenticated trainer with `is_default = false`
- **WHEN** that trainer sends `PUT /api/v1/anamnesis-templates/{id}/shares` with `{ trainerIds: [2, 5] }`
- **THEN** the system returns HTTP 200
- **AND** exactly trainers `2` and `5` are recorded as having access to the template

#### Scenario: A later call fully replaces the previous share set
- **GIVEN** a template currently shared with trainers `[2, 5]`
- **WHEN** the owner sends `PUT /api/v1/anamnesis-templates/{id}/shares` with `{ trainerIds: [5, 9] }`
- **THEN** trainer `2` no longer has access to the template
- **AND** trainers `5` and `9` have access to the template

#### Scenario: A non-owner cannot change the share set
- **GIVEN** a template owned by trainer A
- **WHEN** trainer B (not the owner) sends `PUT /api/v1/anamnesis-templates/{id}/shares`
- **THEN** the system returns HTTP 403

#### Scenario: An admin cannot share a trainer-owned template on the trainer's behalf
- **GIVEN** a template owned by a trainer (non-null `trainer_id`)
- **WHEN** an authenticated admin sends `PUT /api/v1/anamnesis-templates/{id}/shares`
- **THEN** the system returns HTTP 403

#### Scenario: Sharing with a non-trainer id is rejected
- **GIVEN** a template owned by the authenticated trainer
- **WHEN** that trainer sends `PUT /api/v1/anamnesis-templates/{id}/shares` with a `trainerIds` entry that belongs to a `customer` or `admin` user
- **THEN** the system returns HTTP 422

---

### Requirement: Default templates cannot be targeted for sharing

The system SHALL reject `PUT
/api/v1/anamnesis-templates/{anamnesisTemplate}/shares` with HTTP 422
when the target template has `is_default = true`, since default
templates are already visible to every trainer.

#### Scenario: Sharing a default template is rejected
- **GIVEN** a template with `is_default = true`
- **WHEN** an authenticated admin sends `PUT /api/v1/anamnesis-templates/{id}/shares`
- **THEN** the system returns HTTP 422
- **AND** no share records are created for that template

---

### Requirement: A trainer sees templates shared with them, in addition to their own and default templates

The system SHALL include, in `GET /api/v1/anamnesis-templates`, every
template that has been shared with the requesting trainer, in addition
to templates the trainer owns and templates with `is_default = true`.

#### Scenario: Shared template appears in the recipient's list
- **GIVEN** a template owned by trainer A and shared with trainer B
- **WHEN** trainer B sends `GET /api/v1/anamnesis-templates`
- **THEN** the response includes that template

#### Scenario: Unshared private template does not appear for other trainers
- **GIVEN** a template owned by trainer A with `is_default = false`, not shared with trainer C
- **WHEN** trainer C sends `GET /api/v1/anamnesis-templates`
- **THEN** the response does not include that template

---

### Requirement: Sharing grants read access only, never edit or delete rights

A trainer with whom a template has been shared SHALL be able to view the
template (`GET /api/v1/anamnesis-templates/{id}` and its `questions`
sub-resource) but SHALL NOT be able to update or delete it. Only the
original owner retains those rights (see `anamnesis-template-management`
for the full ownership rule).

#### Scenario: Recipient can view a shared template
- **GIVEN** a template owned by trainer A and shared with trainer B
- **WHEN** trainer B sends `GET /api/v1/anamnesis-templates/{id}`
- **THEN** the system returns HTTP 200

#### Scenario: Recipient cannot edit a shared template
- **GIVEN** a template owned by trainer A and shared with trainer B
- **WHEN** trainer B sends `PUT /api/v1/anamnesis-templates/{id}`
- **THEN** the system returns HTTP 403

---

### Requirement: The owner can see the current share state of their template

The system SHALL include a `sharedWithTrainerIds` field (array of
trainer ids) in the `AnamnesisTemplateResource` returned by `GET
/api/v1/anamnesis-templates/{id}`, when the requester is the template's
owner or an admin. The system SHALL NOT include this field for any other
requester, including a trainer the template has been shared with.

#### Scenario: Owner sees the current share list
- **GIVEN** a template owned by the authenticated trainer, shared with trainers `[2, 5]`
- **WHEN** that trainer sends `GET /api/v1/anamnesis-templates/{id}`
- **THEN** the response includes `sharedWithTrainerIds: [2, 5]`

#### Scenario: Share recipient does not see the share list
- **GIVEN** a template owned by trainer A and shared with trainer B
- **WHEN** trainer B sends `GET /api/v1/anamnesis-templates/{id}`
- **THEN** the response does not include a `sharedWithTrainerIds` field

