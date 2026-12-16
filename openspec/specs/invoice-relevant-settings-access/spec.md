# invoice-relevant-settings-access Specification

## Purpose
TBD - created by archiving change fix-trainer-invoice-settings-access. Update Purpose after archive.
## Requirements
### Requirement: Reduced-data invoice-settings endpoint accessible to Admin and Trainer roles

The system SHALL provide a reduced-data settings endpoint
(`GET /api/v1/settings/invoice-relevant`) accessible to authenticated users
with role `admin` or `trainer`. The response SHALL contain exactly the
fields `companySmallBusiness`, `companyBankAccountHolder`,
`companyBankName`, `companyBankIban`, `companyBankBic`, and
`companyPaymentTermWeeks`, and SHALL NOT include any `email_*` setting,
`company_name`, `company_logo`, `company_favicon`, or any other setting not
listed above. This endpoint is additive and does not change the existing
admin-only `GET /api/v1/settings` endpoint (full settings data, including
email templates), which remains unchanged.

#### Scenario: Admin can load invoice-relevant settings
- **WHEN** an authenticated user with role `admin` sends
  `GET /api/v1/settings/invoice-relevant`
- **THEN** the system returns HTTP 200
- **AND** the response contains `companySmallBusiness`,
  `companyBankAccountHolder`, `companyBankName`, `companyBankIban`,
  `companyBankBic`, and `companyPaymentTermWeeks`

#### Scenario: Trainer can load invoice-relevant settings
- **WHEN** an authenticated user with role `trainer` sends
  `GET /api/v1/settings/invoice-relevant`
- **THEN** the system returns HTTP 200
- **AND** the response contains `companySmallBusiness`,
  `companyBankAccountHolder`, `companyBankName`, `companyBankIban`,
  `companyBankBic`, and `companyPaymentTermWeeks`

#### Scenario: Customer role is forbidden on invoice-relevant settings
- **WHEN** an authenticated user with role `customer` sends
  `GET /api/v1/settings/invoice-relevant`
- **THEN** the system returns HTTP 403

#### Scenario: Unauthenticated request is unauthorized on invoice-relevant settings
- **WHEN** an unauthenticated request sends
  `GET /api/v1/settings/invoice-relevant`
- **THEN** the system returns HTTP 401

#### Scenario: Invoice-relevant settings response excludes non-invoice settings
- **WHEN** an authorized user (role `admin` or `trainer`) requests
  `GET /api/v1/settings/invoice-relevant`
- **THEN** the response SHALL NOT include any field derived from an
  `email_*` setting, `company_name`, `company_logo`, or `company_favicon`

#### Scenario: Small-business flag is returned as a boolean
- **GIVEN** the setting `company_small_business` is stored as `"1"`
- **WHEN** an authorized user requests `GET /api/v1/settings/invoice-relevant`
- **THEN** `companySmallBusiness` in the response is the boolean `true`,
  not the string `"1"`

### Requirement: Invoice creation and detail UI use the reduced-data endpoint for the VAT preview

The invoice creation form and the invoice detail view SHALL load
`company_small_business` via `GET /api/v1/settings/invoice-relevant`
instead of the admin-only `GET /api/v1/settings` endpoint, so that the
small-business VAT preview is correct for both Admin and Trainer roles. If
loading this setting fails, the UI SHALL show a visible error indication to
the user instead of silently defaulting the VAT preview.

#### Scenario: Trainer sees correct small-business VAT preview when creating an invoice
- **GIVEN** `company_small_business` is enabled
- **WHEN** an authenticated user with role `trainer` opens the invoice
  creation form
- **THEN** the form shows "Gesamt (netto)" and the §19 UStG notice instead
  of a 19% VAT line

#### Scenario: Trainer sees correct small-business VAT preview when viewing an invoice
- **GIVEN** `company_small_business` is enabled
- **WHEN** an authenticated user with role `trainer` opens the invoice
  detail view
- **THEN** the view shows "Gesamt (netto)" and the §19 UStG notice instead
  of a 19% VAT line

#### Scenario: Failed settings load is visible to the user
- **GIVEN** `GET /api/v1/settings/invoice-relevant` fails (e.g. network
  error or unexpected server error)
- **WHEN** the invoice creation form or invoice detail view attempts to
  load settings
- **THEN** the UI shows a visible error indication to the user, not only a
  console log entry

