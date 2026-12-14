# DEFENSE STUDY SET — AcadAlert (Payments 4-Installment + AI Risk Scoring)

**Ito ang reviewer mo para sa defense.** Nakabalangkas para ma-scan: numerong kabisado →
data model → payment rules → risk scoring pipeline → role features → Q&A → limitations → demo.

---

## 0) ONE-LINER (sagot kapag "Ano ang system n'yo?")

> "AcadAlert is an AI-assisted academic risk monitoring system for Universidad de Dagupan. It
> detects at-risk students per grading period using grades, attendance, and tuition-payment
> evidence; classifies them into Low/Moderate/High with deterministic thresholds; and routes
> verified cases from the Academic Head to the Guidance Counselor. The payment module records
> tuition in four exam-period installments (Prelim, Midterm, Semi-Final, Finals)."

---

## 1) CHEAT SHEET — LIVE NUMBERS (verified sa database, hindi inimbento)

| Sukat | Halaga | Paano nakuha |
|---|---|---|
| Students | **1,585** | `SELECT COUNT(*) FROM students` |
| Parent tuition ledgers | **1,585** | `SELECT COUNT(*) FROM payments` |
| Installment rows | **6,340** | 1,585 × 4 periods |
| Total assessed | **₱43,816,352.00** | `SUM(amount)` parents = `SUM(amount)` installments |
| Total paid | **₱32,118,669.00** | `SUM(paid_amount)` parents = installments |
| Payment history rows | **1,291** | `payment_history` |
| Risk scores | **4,715** | 1,585 × 3 grading periods |
| Students with past-due balance | **550** | `COUNT(DISTINCT student_id) WHERE status='Overdue'` |
| Bands (live config) | **Low 0–40 · Moderate 41–75 · High 76–100** | `risk_thresholds` row id=1 |
| Automated tests | **242 passing** | `php artisan test` |

**Risk distribution (risk_scores):**

| Period | Low | Moderate | High |
|---|---|---|---|
| Prelim | 8 | 178 | 1,379 |
| Midterm | 43 | 205 | 1,337 |
| Finals | 7 | 175 | 1,383 |

**Installment status snapshot (stored, naka-freeze sa backfill):**

| Period | Paid | Overdue |
|---|---|---|
| Prelim | 1,259 | 326 |
| Midterm | 1,164 | 421 |
| Semi-Final | 1,060 | 525 |
| Finals | 1,035 | 550 |

> ⚠️ Tandaan: ang **stored status** ay snapshot lang. Ang **live** status na nakikita ng UI at AI ay
> **kinokompute** base sa balance + due date (`summarize()`), kaya laging tama kahit lumipas ang
> panahon.

---

## 2) DATA MODEL

### Bagong tables (3)

| Table | Layunin | Key constraints |
|---|---|---|
| `payment_installments` | Apat na exam-period row per tuition ledger | `UNIQUE(payment_id, installment_period)`; `balance` ay **generated column** = `amount - paid_amount`; index sa `(installment_period, status, due_date)` |
| `payment_schedule` | Per SY + semester na due dates at weights | `UNIQUE(school_year, semester, installment_period)` |
| `payment_history.payment_installment_id` | Naka-link ang audit row sa specific period | nullable FK, `ON DELETE SET NULL`; legacy rows = `null` |

### Preserved tables (hindi ginalaw)

- `payments` — ang parent ledger (1,585 rows). **Hindi ni-rewrite.**
- `payment_history` — 1,291 rows. Legacy rows intact; **3** ang may `payment_installment_id`
  (mga bagong record pagkatapos ng feature).

### `payment_schedule` (live values)

| Period | Order | Weight | Due date |
|---|---|---|---|
| Prelim | 1 | 25.00 | 2026-05-21 |
| Midterm | 2 | 25.00 | 2026-06-20 |
| Semi-Final | 3 | 25.00 | 2026-07-20 |
| Finals | 4 | 25.00 | 2026-08-19 |

> Ang due dates ay **placeholder pa** — papalitan ng official university deadlines kapag na-publish.

### Schema na "hindi namin hinawakan"

- `academic_calendar` — **tatlong grading periods** (Prelim / Midterm / Finals). Ito ang basehan ng
  grades at attendance.
- `risk_scores` — isang row per student per grading period (may `financial_snapshot`,
  `ai_risk_level`, `ai_explanation`).
- `risk_thresholds` — configurable bands ng admin.

---

## 3) PAYMENT RULES (ito ang madalas itanong — kabisaduhin ang logic)

### 3.1 Pagsplit ng amount (dalawang hakbang)

**Hakbang 1 — Split sa 4 periods** (`PaymentInstallmentService::splitAmount()`):

```
installment_i = round( total × weight_i / Σweights , 2 )
last installment = total − Σ(all previous)     ← rounding remainder dito napupunta
```
Ganito kaya **eksaktong tugma** ang suma (walang nawawalang sentimo).

**Hakbang 2 — Distribution ng paid (oldest-first)** (`distributePaid()`):

- Ibinabayad ang existing `paid_amount` sa **Prelim muna**, tapos Midterm, Semi-Final, Finals.
- **Legacy overpayment**: ang sobrang bayad ay **naka-carry** sa huling installment (nagiging
  **credit**, negatibong balance) — hindi ito tinatapon, dahil mababali ang parent/installment
  reconciliation.

### 3.2 Effective status (derived, hindi stored)

```
balance ≤ 0.01                     → Paid
balance > 0 at due_date < today    → Overdue
paid > 0 (hindi pa due)            → Partial
paid = 0 (hindi pa due)            → Unpaid
```

**Bakit derived?** Dahil ang admin "record payment" ay nagsusulat lang ng Paid/Partial/Unpaid —
**hindi kailanman Overdue**. Kaya kung nakabase lang tayo sa stored value, **hindi lalabas ang
Overdue** kahit lumipas na ang due date. Ang derivation ay nag-aayos nito.

Buong-student aggregate (`aggregateStatus()`): kung **zero ang balance** → Paid; kung **may
past-due na balance** → Overdue; kung may bayad → Partial; kung wala → Unpaid.

### 3.3 Permit status (derived, hindi stored)

| Kondisyon | Permit status |
|---|---|
| balance ≤ 0.01 | **Cleared** |
| may balance + past due date | **Blocked** |
| may partial payment | **Partial** |
| may balance, hindi pa due | **Pending** |

**Blocked period** = ang **unang Overdue** installment na may balance; kung wala pang overdue, ang
**pinaka-unang bukas** (may balance) na period. Ito ang period na humaharang sa permit.

### 3.4 Legacy anchor (bakit hindi nagbago ang dates/overdue)

Ang **unang bukas** na installment ay **humihiram** ng due date ng parent ledger; ang natitira ay
naka-space ng `due_interval_days = 30`. **Bakit?** Para ang aggregate due date at **days-overdue**
ay **hindi magbago** nang hatiin ang isang row sa apat — **preserved ang dating evidence**.

### 3.5 Backfill safety

- Command: `php artisan payments:backfill-installments`
- Flags: `--dry-run` (build & report lang), `--fresh` (burahin muna ang rows), `--export=` (JSON
  output para sa mock API), `--chunk=200`
- Bago mag-insert, chine-check ang **existing counts per payment** para hindi mag-doble.
- May **reconciliation report**: comparahin ang `SUM(amount)` / `SUM(paid_amount)` ng installments
  vs parents.

---

## 4) FLOW PER ROLE (updated)

| Role | Ano ang nakikita / ginagawa |
|---|---|
| **Admin** | Nagre-record ng bayad sa **specific installment period** (hindi buong semester). Transaction: update installment → recompute aggregate → update parent → insert `payment_history` (may `payment_installment_id`) → audit log → mirror sa mock API **pagkatapos ng commit** |
| **Student** | Personal dashboard + financial overview: balance, **4 installment badges**, status per period, permit state |
| **Guidance Counselor** | Case record na may **financial context** (snapshot + blocked period + balance), plus risk factors |
| **Academic Head** | Department dashboard na may flagged students + payment status; nakikita ang **blocked period**; nag-e-escalate ng case pataas sa Guidance kasama ang financial basis |

---

## 5) RISK SCORING PIPELINE (pinakamahalagang parte ng defense)

### 5.1 Step-by-step (10 steps)

1. **Trigger** — Academic Head ini-run ang block risk scoring (block + grading period + school year).
2. **Cache check** — `RiskScoringCacheService`, **TTL 60 min** per (block, period, SY). Kapag hit,
   **walang AI call** — bumabalik agad ang dating resulta.
3. **Fetch students** — active students ng block.
4. **Build evidence** — grades per subject, attendance metrics, previous risk, program, financial
   snapshot.
5. **High-priority sort** — ang students na `avg_grade < 75` **O** `attendance < 75` **O**
   `payment_status = Overdue` ay **inunang** i-batch, para kung maabort ang run, nasa unang batch na
   ang critical cases.
6. **Batching** — **5 students per AI call**, may **4-segundong delay** bawat batch (free-tier
   friendly cadence).
7. **AI response** — per student: `risk_score` (0–100), `risk_level` (sariling hula), `risk_factors[]`,
   `explanation`.
8. **Deterministic classification** — `RiskThresholdService::levelFor(score)` → **Low/Moderate/High**.
   Ang label ng AI ay itinatabi as **`ai_risk_level`** (audit comparison, hindi official).
9. **Save** — **delete-then-insert** per (student, period, SY) → **hindi nagdu-duplicate** kahit
   i-rerun.
10. **Cache the result** — 60 min TTL.

### 5.2 AI INPUTS per student (exact field list — dito nakasalalay ang bias ng AI)

```
student_id, name, avg_grade, total_subjects, failing_count (grades < 75),
attendance_rate, absences, lates,
payment_status, outstanding_balance, tuition_amount, paid_amount,
payment_due_date, days_overdue,
payment_installments   → e.g. "Prelim=Paid; Midterm=Overdue; Semi-Final=Unpaid"
payment_blocked_period → e.g. "Midterm"  (kung may naka-block)
previous_risk          → para may trend/context sa nakaraang period
individual_subject_grades → listahan ng BAWAT subject (code, name, grade)
```

### 5.3 AI instructions at weights (direkta sa prompt)

- **Bawat subject grade** ang sinusuri — hindi lang average.
- `failing_count` = subjects na **below 75**.
- Finance = **CONTRIBUTING factor, never the only one**.
- **4 installments**: unpaid/partial na lagpas na sa due date → Overdue ang overall at **naka-block
  ang exam permit** ng period; future-due unpaid = **Pending/Unpaid, hindi Overdue**.
- Kapag blocked, **ipangalan ang period** sa risk factor — hal. *"Unpaid Midterm tuition
  installment"*.
- **Weighting guide (0–100):**

| Evidence | Max dagdag sa score |
|---|---|
| Paid o No Record | **0** (neutral) |
| Partial | **+5** |
| Unpaid (future due date) | **+10** |
| Overdue o malaking balance | **+15** |

- I-echo **exactly** ang `student_id`, **eksaktong N objects**, **JSON array lang** ang sagot.

### 5.4 Bands at determinism

```
LIVE (risk_thresholds id=1, updated 2026-09-26)
  low_threshold = 40   moderate_threshold = 75   high_threshold = 76
  → Low: 0–40        Moderate: 41–75        High: 76–100

CODE DEFAULTS (kapag walang row sa table)
  low 40 / moderate 70 / high 71   → Low: 0–40  Moderate: 41–70  High: 71–100
```

**Validation rules** (para hindi mabutas ang classification):

- Lahat ng threshold ay **0–100**.
- `low < moderate < high`.
- **`high = moderate + 1`** — kailangang **contiguous** ang bands para **walang score na
  unclassified**.

> **Deprecated**: ang `grade_weight = 0.60` at `attendance_weight = 0.40` ay **schema defaults lang
> na naiwan** — hindi na ginagamit ng scoring at hindi na isinusulat ng admin UI. Ang weighting ay
> nasa **AI prompt**, at ang classification ay nasa **bands**.

### 5.5 Reliability engineering (isagot kapag tinanong ang robustness)

| Mechanism | Detalye |
|---|---|
| **Batch retry** | Kung may student na hinalaing hindi isinauli ng AI, **re-ask** (limit 2), may delay |
| **Fail loudly** | Kung incomplete pa rin → `AIStudioApiException` — **hindi tahimik na mali** ang data |
| **Cache** | 60 min TTL per (block, period, SY); may `flushExpired()` |
| **Timeouts** | `max_execution_seconds = 300` para sa mahabang synchronous AI endpoints |
| **Auditability** | Naka-store ang `financial_snapshot`, `ai_risk_level`, `ai_explanation`, `risk_factors` |
| **Same evidence** | `RiskScoringService::getFinancialStatuses()` ay **shared** sa intervention generation — pareho ang payment evidence na nakikita ng risk at recommendation prompt |

---

## 6) TERMINOLOGY — huwag ipagkamali (paboritong tanong ng panel)

| Termino | Kahulugan | Bilang |
|---|---|---|
| **Payment periods** | Billing milestones: Prelim, Midterm, Semi-Final, Finals | **4** |
| **Academic grading periods** | Basehan ng grades/attendance sa `academic_calendar` | **3** (Prelim, Midterm, Finals) |
| **Effective status** | Kinokompute mula balance + due date (Paid/Overdue/Partial/Unpaid) | derived |
| **Stored status** | Ang naka-save sa row (snapshot sa backfill) | snapshot |
| **Permit status** | Cleared / Blocked / Partial / Pending | derived |
| **Blocked period** | Ang period na humaharang sa permit | derived |
| **risk_score** | AI score 0–100 | AI |
| **risk_level** | Official band result (Low/Moderate/High) | deterministic |
| **ai_risk_level** | Sariling label ng AI (audit lamang) | AI |
| **financial_snapshot** | Nakaimbak na payment evidence sa panahon ng scoring | audit |

---

## 7) LIKELY DEFENSE QUESTIONS + SAGOT

### A. Tungkol sa payment

**Q1: Bakit apat ang installment pero tatlo ang grading period?**
> "Magkaibang domain po. Ang **payment periods** ay billing milestones ng school — apat ang bayaran.
> Ang **academic calendar** ay tatlong grading periods para sa grades at attendance. Sinadya naming
> **hindi paghaluin** — hindi ginagalaw ng payment logic ang grade o attendance computation."

**Q2: Paano n'yo nasiguro na tama ang hatian ng pera?**
> "Dalawang hakbang: (1) **weighted split** na may 25% kada period, at ang **rounding remainder** ay
> ibinibigay sa huling installment; (2) **oldest-first distribution** ng existing paid amount. Kaya
> **eksaktong tugma** — ₱43,816,352.00 assessed at ₱32,118,669.00 paid, pareho ang parent at
> installment."

**Q3: May nawalang data ba noong inhati ang ledger?**
> "Wala po. **Hindi namin ni-rewrite** ang `payments` — 1,585 rows pa rin, at 1,291 ang
> `payment_history`. Ang installment ay **hinango** sa parent, at may **reconciliation report** sa
> backfill command."

**Q4: Bakit Overdue ang status kahit hindi Overdue ang naka-save?**
> "Dahil **derived** po ang status. Ang admin recording ay nag-e-save lang ng Paid/Partial/Unpaid —
> hindi kailanman Overdue. Kaya kinokompute namin base sa **balance + due date** para laging tama,
> kahit lumipas ang panahon nang walang bagong record."

**Q5: Paano ang overpayment?**
> "Naka-**carry as credit** sa huling installment — hindi tinatapon. May legacy student na may
> **₱1,989** na sobra, at naka-preserve pa rin ito. Kapag winaksi namin, mababali ang
> parent/installment reconciliation."

**Q6: Ano ang nangyari sa due dates?**
> "Ang **unang bukas** na installment ay **humihiram** ng due date ng parent ledger — para **hindi
> magbago** ang aggregate days-overdue. Ang natitira ay naka-space ng **30 days**. Sa ngayon ang
> `payment_schedule` ay may seeded dates pa (May 21 → Aug 19), at **papalitan** ng official deadlines
> ng university."

**Q7: Saan naka-link ang audit trail?**
> "Ang `payment_history` ay may bagong **`payment_installment_id`**. Ang bagong recording ay naka-link
> sa **specific period**. Ang **legacy rows** ay `null` — pre-feature sila. Hindi namin pineke ang
> link dahil walang basehan noong panahon na 'yon."

**Q8: Bakit may 550 na blocked?**
> "Kanila pong **Finals installment** ang hindi pa bayad at lagpas na sa due date. Nested ito —
> sunod-sunod ang bayad (Prelim → Finals), kaya ang hindi pa bayad sa Prelim ay hindi pa rin bayad sa
> mga sumunod. Ang unang overdue na may balance ang aming **blocked period**."

### B. Tungkol sa risk scoring at AI

**Q9: Paano kinocompute ang risk score?**
> "Ang **AI** ang nagbibigay ng **score 0–100** base sa evidence: bawat subject grade, failing count,
> attendance rate, absences, lates, payment status, balance, due date, days overdue, at kung aling
> period ang unpaid. Sumasagot din siya ng **risk factors** at explanation. Pero ang **level** ay
> hindi AI — **deterministic bands** ang nag-aassign."

**Q10: Ano ang parameters at basehan?**
> "Grades at attendance ang **primary**. Ang finance ay **contributing** — max **+15** lang sa 0–100;
> ang Partial **+5**, Unpaid future-due **+10**, Overdue/malaking balance **+15**. Kapag Paid o walang
> record, **neutral**. Ang rationale: 'yung hindi nakapag-exam o nakapasok dahil sa unpaid tuition ay
> bumababa ang grade at attendance — kaya **indirect** ang epekto ng finance."

**Q11: Paano naging Low/Moderate/High?**
> "Sa score, base sa bands: **Low 0–40, Moderate 41–75, High 76–100**. Ito ang **live config** sa
> `risk_thresholds`, at **configurable** ng admin. May validation na `high = moderate + 1` para
> **walang score na unclassified**."

**Q12: Bakit hindi AI ang nagsasabi ng level?**
> "Para **reproducible at defensible**. Kung AI ang magde-decide ng level, parehong score ay maaaring
> magkaibang label sa magkaibang run — mahirap i-audit. Ang AI ay **score**, ang system ay
> **classification**. Itinatabi namin ang `ai_risk_level` para makita ang divergence."

**Q13: Paano mo alam na hindi hallucination?**
> "Tatlong control po: (1) **strict JSON contract** — required ang `student_id`, `risk_score`,
> `risk_level`, at kailangang i-echo ang ID para mamap; (2) **completeness check** — kung may student
> na wala sa response, **retry** (limit 2), at kung kulang pa rin, **mag-throw ng exception**;
> (3) **deterministic band** ang final label, kaya hindi maaaring mag-imbento ng classification."

**Q14: Bakit mataas ang High count?**
> "Tatlong dahilan po: **(1)** ang High band ay nagsisimula sa **76**; **(2)** ang dataset ay
> **seeded/mock** para sa testing — sadyang may failing grades at overdue; **(3)** ang AI ay madaling
> magbigay ng mataas kapag pinagsama ang failing subjects + low attendance + overdue. Kapag **real
> data** at na-calibrate ang bands, bababa ang High."

**Q15: National/global ba ang threshold? May basis?**
> "Hindi po national — **institutional policy** siya, at **configurable**. Ang default ay nasa code
> (40/70/71) at ang live policy ay nasa DB (40/75/76, updated 2026-09-26), kaya **hindi kailangang
> mag-deploy** kapag nag-adjust ang school."

**Q16: Bakit 5 per batch at may delay?**
> "Dahil sa **AI free-tier rate limit** — 5 students per call at **4 segundong delay** bawat batch,
> naaayon sa `AI_STUDIO_BATCH_*` config. May **60-minute cache** din para hindi paulit-ulit ang AI
> call sa parehong block + period."

**Q17: Ano ang nangyari sa previous risk?**
> "Ipinapadala namin ang `previous_risk` (nakaraang grading period) bilang context — para may
> **trend** ang AI sa assessment, at makikita ng Academic Head ang pagbabago ng classification."

**Q18: Bakit ginamit ang finance kung academic risk ang focus?**
> "Dahil ang finance ay **kabilang sa academic outcome** — 'yung blocked exam permit ay direktang
> nagpapababa ng grade. Pero nilagay namin itong **contributing lamang (max +15)** para hindi maging
> 'financial profiling' ang system; **academic basehan** pa rin ang nangingibabaw."

### C. Tungkol sa system at validation

**Q19: Paano n'yo tini-test?**
> "**242 automated tests** ang pumapasa — may unit tests sa installment service at repository/prompt,
> at may feature tests sa UI, payment recording, risk configuration, at classification pipeline. May
> **test double** din ang AI (`RiskClassificationPipelineTest`), kaya nasusubukan ang buong pipeline
> kahit walang live AI call."

**Q20: Paano kung down o mabagal ang AI?**
> "May **retry limit 2** at may **60-minute cache**. Kung tuluyang mabigo, **nag-fail ng malinaw** ang
> system at naka-log ang omitted student IDs — **hindi kami nagsasave ng maling score**. Ang dating
> cached na resulta ay nananatili bilang reference."

**Q21: Anong AI ang ginagamit?**
> "Isang external AI endpoint, naka-configure sa `services.aistudio` (api key, url, timeout, batch
> size, cache TTL, retry limits). **Pluggable** ito — puwedeng magpalit ng provider nang hindi
> binabago ang scoring logic, dahil ang level ay **band-driven**."

**Q22: Ano ang bago? Bakit capstone-able ito?**
> "Dati, **one-row tuition** lang at **manual** ang risk identification. Ngayon: **(a)** apat na
> installment na tumutugma sa exam periods, **(b)** derived status na hindi nanganganib maluma,
> **(c)** AI-assisted scoring na may **deterministic, auditable classification**, at **(d)** end-to-end
> routing: Admin records → Student at Academic Head nakikita → Counselor tumatanggap ng case.
> **Integrated**, hindi isolated features."

---

## 8) LIMITATIONS + FUTURE WORK (magandang sagutin nang bukas — plus points ito)

| Limitation | Honest na sagot | Future work |
|---|---|---|
| `payment_schedule` due dates ay **seeded placeholder** | Kinilala; hindi pa official university calendar | Papalitan ng official deadlines; admin-managed na schedule UI |
| Legacy `payment_history` (1,291 rows) ay **walang installment link** | Pre-feature ang data; hindi kami nag-imbento ng mapping | Optional heuristic backfill na may review |
| Ang paid ay **oldest-first** sa backfill | Simpleng rule na **preserved ang parent totals** | Per-period manual allocation kung kailangan ng per-period audit |
| Thresholds ay **institutional**, hindi validated sa real cohort | Seeded/mock dataset pa | Calibration study gamit ang tunay na historical cohort |
| AI score ay **non-deterministic** sa score level | Pero ang **level** ay deterministic | Multi-run averaging o rubric-based score para mas stable |
| Finance ay **+15 lang** ang max impact | Sinadya, para hindi maging financial profiling | Optional **rule-based override** kapag severe (hal. 3+ overdue periods) |

---

## 9) DEMO / VERIFICATION COMMANDS (para may proof ka kapag tinanong)

```powershell
# Buong test suite (242 tests)
php artisan test

# Ilang test na may kinalaman sa payments at risk
php artisan test --filter=PaymentInstallment
php artisan test --filter=Risk

# Backfill ng installments — safe check muna, walang isusulat
php artisan payments:backfill-installments --dry-run

# Rebuild + JSON export para sa mock API
php artisan payments:backfill-installments --fresh --export=payment_installments.json

# Reconciliation summary (counts + SUM(amount) + SUM(paid_amount) vs parents)
php artisan payments:backfill-installments --dry-run
```

**SQL na pwedeng i-paste kapag hinanap ang bilang (phpMyAdmin):**

```sql
SELECT COUNT(*)                             AS installments FROM payment_installments;      -- 6340
SELECT SUM(amount)                          AS assessed     FROM payment_installments;      -- 43816352.00
SELECT SUM(paid_amount)                     AS paid         FROM payment_installments;      -- 32118669.00
SELECT SUM(amount)                          AS assessed_parents FROM payments;             -- 43816352.00
SELECT COUNT(DISTINCT student_id)           AS blocked      FROM payment_installments
  WHERE status = 'Overdue';                                                                  -- 550
SELECT grading_period, risk_level, COUNT(*) FROM risk_scores
  GROUP BY grading_period, risk_level ORDER BY grading_period;   -- 4715 rows total
SELECT low_threshold, moderate_threshold, high_threshold FROM risk_thresholds;  -- 40 / 75 / 76
```

---

## 10) TOP 10 NA DAPAT TANDAAAN (memorize before defense)

1. **1,585 students · 6,340 installments · ₱43,816,352 assessed · ₱32,118,669 paid** (tugma).
2. **4 payment periods** (Prelim, Midterm, Semi-Final, Finals) — **25% each**; **3 grading periods**.
3. Status ay **derived** mula **balance + due date** — hindi stored, kaya hindi naluluma.
4. **550** students ang **blocked** (past-due balance) — unang overdue na may balance ang blocked period.
5. **AI = score 0–100 + risk factors + explanation**; ang **LEVEL = deterministic bands**.
6. Bands: **Low 0–40 · Moderate 41–75 · High 76–100** (configurable, live sa DB).
7. Finance = **contributing lamang**: Partial **+5**, Unpaid **+10**, Overdue **+15**.
8. **4,715 risk scores** = 1,585 × 3 grading periods; **High ang pinakamarami** (seeded data).
9. **Batching 5 per call · 4s delay · 60-min cache · retry 2 · fail loudly** kung kulang ang AI output.
10. **242 tests passing**, parent ledger **hindi ni-rewrite**, may **unique constraint** at
    **delete-then-insert** para walang duplicate.

---

> **Kapag kinakabahan ka sa isang tanong:** sabihin ang **logic**, hindi ang numero.
> "Ang principle po, derived ang status mula balance at due date, at deterministic ang classification
> mula sa bands — kaya reproducible."





