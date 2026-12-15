## ADDED Requirements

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
