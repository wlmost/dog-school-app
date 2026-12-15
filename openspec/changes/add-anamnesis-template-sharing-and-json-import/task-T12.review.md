# Review: T12

**Gesamtempfehlung:** ok

## Muss (blockiert Abnahme)
(keine)

## Sollte (vor Merge erledigen, kann diskutiert werden)
- **[Konsistenz/DRY]** `frontend/src/api/anamnesis.ts:160`: `anamnesisTemplatesApi.duplicate()` setzt weiterhin `isDefault: false` in seinem inline erzeugten `newTemplate`-Payload, der per `apiClient.post()` direkt gesendet wird (umgeht den in dieser Task bereinigten Typ von `createTemplate()`). Die Begründung in `task-T12.notes.md:25-29` (außerhalb Task-Scope, Backend ignoriert das Feld, kein Build-Risiko) ist nachvollziehbar und technisch korrekt — das Feld wird serverseitig verworfen (vgl. `backend/app/Support/AnamnesisTemplatePayload.php:16,24`, `backend/app/Http/Requests/StoreAnamnesisTemplateRequest.php:34`). Dennoch widerspricht das stehenbleibende `isDefault: false` genau der Motivation der Task ("toter, potenziell irreführender Code", `tasks.md:328-331`) — nur eben an einer Nachbarstelle in derselben Datei, die im selben Review-Zyklus sichtbar ist. Vorschlag: In einem Folge-Task (oder als Nachtrag zu T12, da minimal) auch hier `isDefault: false` entfernen, damit `anamnesis.ts` nicht zwei unterschiedliche "Sauberkeitsstände" für denselben toten Wert enthält.

## Könnte (optional, Verbesserung)
- **[Lesbarkeit]** `frontend/src/api/anamnesis.ts:105-118` und `:120-134`: `createTemplate()` und `updateTemplate()` duplizieren die `questions`-Array-Struktur (Felder `questionText`, `questionType`, `isRequired`, `options`, `order`) nahezu identisch zu `AnamnesisQuestion` (Zeile 17-26) bzw. zu `create()`/`update()` (Zeile 91, 96), die bereits generische, auf `AnamnesisTemplate` basierende Typen verwenden. Keine Verschlechterung durch diesen Diff, aber bei künftigen Änderungen an der Question-Struktur müssten mehrere Stellen synchron gepflegt werden (DRY). Nicht Teil dieser Task, daher kein Muss/Sollte.

## Lob
- Die Scope-Erweiterung auf `frontend/src/api/anamnesis.ts` ist sauber begründet und durch `grep -rn "createTemplate" frontend/src` tatsächlich verifizierbar (einziger Aufrufer ist `AnamnesisTemplateFormModal.vue:408`) — ich konnte das unabhängig nachvollziehen und bestätigen; ohne die Typanpassung hätte der verbleibende Payload in `save()` tatsächlich keinen gültigen `createTemplate()`-Aufruf mehr ergeben (Pflichtfeld `isDefault: boolean` im alten Parametertyp).
- Die Behauptung, das Backend ignoriere `isDefault`/`is_default` aus dem Request-Body seit T03, ist durch `backend/app/Support/AnamnesisTemplatePayload.php:16,24`, `backend/app/Http/Requests/StoreAnamnesisTemplateRequest.php:34` und `backend/app/Http/Requests/UpdateAnamnesisTemplateRequest.php:33,56` belegt — die Änderung ist damit tatsächlich verhaltensneutral.
- Alle drei Akzeptanzkriterien aus `tasks.md:332-336` sind durch den Diff erfüllt: Payload ohne `isDefault` (`AnamnesisTemplateFormModal.vue:392-399`), keine betroffenen Vitest-Tests vorhanden (nachvollziehbar, da weder eine Komponenten-Testdatei noch `createTemplate`/`updateTemplate`-Tests existieren), und laut Notes läuft `npm run build` fehlerfrei.
