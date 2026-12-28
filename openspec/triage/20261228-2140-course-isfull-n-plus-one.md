# Triage: N+1-Potenzial in `Course::isFull()` / `TrainingSession::isFull()`

**Pfad:** klein (voraussichtlich, final durch Architekten zu bestätigen)
**Herkunft:** Review- und Architekten-Abnahme von `add-dog-customer-overview-page`
(2026-12-28), auf Nachfrage des Users über den reinen Anamnesen-Fall hinaus
geprüft.

## Befund

`backend/app/Models/Course.php:122-132` (`isFull()`) führt bei jedem Aufruf
eine frische Query `$this->sessions()->where('status', 'scheduled')->get()`
aus, unabhängig davon, ob `sessions` bereits eager geladen ist. Pro
zurückgegebener (ggf. bereits geladener) Session ruft es zusätzlich
`$session->isFull()` auf (`backend/app/Models/TrainingSession.php:120-124`),
was wiederum `$this->bookings()->where('status', 'confirmed')->count()`
ausführt — ebenfalls immer eine frische Query.

`CourseResource` (`backend/app/Http/Resources/CourseResource.php`) und
`TrainingSessionResource` (`backend/app/Http/Resources/TrainingSessionResource.php`)
rufen `isFull()` direkt (nicht hinter `whenLoaded(...)`) auf — bei jeder
Serialisierung mehrerer Kurse/Sessions entsteht so ein klassisches N+1.

Neu relevant geworden durch `GET /api/v1/dogs/{dog}/overview`
(`add-dog-customer-overview-page`), das `CourseResource::collection($courses)`
für die deduplizierte Kursliste eines Hundes ausliefert — allerdings ist diese
Liste typischerweise klein (wenige distinkte Kurse pro Hund), der reale
Performance-Impact dadurch begrenzt.

## Warum hier nicht gefixt

Ein sicherer Fix würde entweder:
- `Course::isFull()`/`TrainingSession::isFull()` relationLoaded-bewusst machen
  (prüfen, ob `sessions`/`bookings` bereits geladen sind, sonst wie bisher
  nachladen) — das ist für sich genommen unkritisch (reine Performance-
  Optimierung, kein Verhaltensunterschied für bestehende Aufrufer).
- **Aber:** Um das in `DogController::overview()` tatsächlich auszunutzen,
  müssten `courses.sessions.bookings` eager geladen werden — das würde über
  `whenLoaded('sessions')` in `CourseResource` **ungewollt zusätzliche Felder**
  (komplette Session-/Buchungsdaten) in die Overview-Response einschleusen,
  die laut `specs/dog-team-overview/spec.md` nicht vorgesehen sind. Das wäre
  eine ungeplante API-Shape-Änderung ohne Review/Tests dafür.

Ein korrekter Fix berührt daher entweder geteilten, an mehreren Stellen
genutzten Model-Code (`Course`, `TrainingSession`) oder eine geteilte Resource
(`CourseResource`) — beides außerhalb des Scopes von
`add-dog-customer-overview-page` und mit Regressions-Potenzial für andere
Features (z. B. Kurs-Übersichtslisten), das nicht im Rahmen dieses kleinen
Fixes mitgetestet werden kann.

## Empfehlung

Eigener kleiner Change: `Course::isFull()`/`TrainingSession::isFull()`
relationLoaded-bewusst machen (Performance-Optimierung ohne
Verhaltensänderung), plus gezielter Test, der beide Pfade (geladen/nicht
geladen) abdeckt. Kein Scope für `CourseResource`-Shape-Änderungen nötig,
solange niemand `courses.sessions` eager lädt, ohne das auch in der Response
haben zu wollen.
