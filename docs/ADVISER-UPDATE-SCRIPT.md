# Adviser Update Script — AcadAlert (Payments + Risk Scoring)

**Layunin:** Ito ang eksaktong sasabihin sa adviser check-in. **≈3 minuto** kung tuloy-tuloy.
**Wika:** Taglish. Puwedeng i-English ang technical terms (installment, risk scoring, threshold).

**Paano gamitin:**
- **SCRIPT** → basahin/bigkasin nang tuloy-tuloy. Ito ang aktwal na sasabihin.
- **CHEAT SHEET** → 10 numerong dapat kabisado (para hindi ka mag-stammer kapag tinanong).
- **FOLLOW-UP ANSWERS** → pang-backup lang kapag may tanong. Huwag nang basahin kung walang tanong.

---

## SCRIPT

### 1) Opening (15 sec)

"Ma'am/Sir, may dalawang malaking update po kami sa system — 'yung **AcadAlert**, ang academic
risk monitoring system ng Universidad de Dagupan. Una, 'yung **payment module** ginawa naming
**four-installment**, tumutugma sa exam periods. Pangalawa, 'yung **risk scoring** — ipapaliwanag ko
rin po kung paano kinocompute ang **Low, Moderate at High**, at kung ano ang basehan ng AI."

### 2) Ano ang binago sa payment (1 min)

"Dati po, isang row lang ang tuition ng isang student per semester. Ngayon, hinati namin siya sa
**apat na installment** — **Prelim, Midterm, Semi-Final, Finals** — **25%** bawat isa, at may
sariling **due date**.

Base po ito sa aktwal naming data: **1,585 students** ang may tuition ledger, at nabuo ang
**6,340 installment rows** — apat kada student.

Ang mahalaga po, **hindi namin ginalaw ang dating records**. Ni-preserve namin 'yung original
ledger, at ang installment ay hinango roon. Kaya ang total ay **eksaktong tugma**:

| Sukat | Halaga |
|---|---|
| Total assessed | **₱43,816,352.00** |
| Total paid | **₱32,118,669.00** |

Pareho ang parent ledger at ang installment — walang nawala, walang naidagdag. Kahit 'yung lumang
**overpayment** ng isang student, naka-carry pa rin as **credit** sa Finals installment."

### 3) Paano nade-determine ang status (30 sec)

"Ang status po **hindi namin sinusulat nang manual** — **kinokompute** namin base sa **balance** at
**due date**. Ito po ang rule:

- **Paid** → kung zero na ang balance
- **Overdue** → may balance pa at lumampas na ang due date
- **Partial** → may naibayad pero may natira, at hindi pa due
- **Unpaid** → wala pang bayad at hindi pa due

Tinatawag namin itong **effective status**, kasi derived siya — hindi basta nakapaloob sa row. Dahil
dito, kahit luma ang ledger, tama pa rin ang label. Sa ngayon, **550 students** ang may open na
past-due balance — 'yung exam period na hindi pa bayad, tinatawag naming **blocked period**, kaya
naka-hold ang permit."

### 4) Bagong flow bawat role (45 sec)

"Nagbago po ang flow, at may updated flowchart kami sa docs para sa apat na role.

- **Admin** — hindi na buong semester ang binabayaran; **pinipili kung aling exam period**. Mas
  malinaw ang audit trail kasi ang history row naka-link na sa specific installment.
- **Student** — makikita niya ang **apat na badge**, kung alin ang Paid, Partial, o Overdue, at
  kung alin ang naka-block.
- **Guidance Counselor** — may kasamang **financial context**: kung anong period ang blocked at
  magkano ang balance, kasama sa case record.
- **Academic Head** — nakikita agad kung **aling payment period** ang humaharang, at kasama ito sa
  basis na ipinapadala pataas sa escalation."

### 5) Risk scoring — paano kinocompute (1 min)

"Ito po 'yung risk engine. Bawat **grading period** — **Prelim, Midterm, Finals** — sinusuri ang
bawat student, tapos ipinapadala sa **AI** ang mga data na ito:

- **Bawat subject grade** — hindi lang average, **lahat ng grade** nakikita ng AI
- **Failing count** — bilang ng subject na **below 75**
- **Attendance rate**, absences, lates
- **Payment evidence** — status, balance, due date, days overdue, at kung anong period ang unpaid

Binibigyan ng AI ng **score na 0–100**, at kasama ang **risk factors** at explanation.

Ang basehan po ng AI: **grades at attendance ang primary**; ang finance ay **contributing factor
lamang** — hindi siya nag-iisang dahilan. Ang logic: 'yung hindi makapag-exam o makapasok dahil sa
unpaid tuition, bumababa ang grade at attendance. Ang weighting guide namin:

| Payment evidence | Impact sa score |
|---|---|
| Paid o No Record | neutral (wala) |
| Partial | up to **+5** |
| Unpaid (future due date) | up to **+10** |
| Overdue o malaking balance | up to **+15** |

Tapos, ang **final level, hindi na AI ang nag-aassign** — **ang system na ang nagde-determine** base
sa score at sa configured bands:

| Level | Score range |
|---|---|
| **Low** | **0 – 40** |
| **Moderate** | **41 – 75** |
| **High** | **76 – 100** |

Ang level na sinabi ng AI ay itinatabi rin namin as **`ai_risk_level`** para may audit trail — pero
ang **official classification** ay galing sa **band**, kaya **deterministic at reproducible**. Kahit
magpalit ng AI model, pareho pa rin ang classification."

### 6) Integrity + closing (30 sec)

"Sa ngayon po, **4,715 risk scores** na ang na-generate — 1,585 students times 3 grading periods.
Tama po 'yung distribution: mas marami ang High dahil ang High band ay nagsisimula sa **76**, at
ang dataset na ginagamit namin ay **seeded/mock data** para sa capstone — sadyang may mga failing
grades at overdue balances para ma-test 'yung monitoring features.

Sa implementation po: **242 automated tests** ang pumapasa, may **60-minute cache** ang risk scoring
para hindi ma-rate-limit ang AI, at may **batch retry** kung may maiwang student ang AI sa response.

Kapag gusto n'yo po, puwede naming i-demo 'yung admin recording ng isang installment, 'yung student
page, at 'yung risk scoring run mismo."

---

## CHEAT SHEET — 10 numerong dapat kabisado

| # | Numero | Ano ito |
|---|---|---|
| 1 | **1,585** | Students na may tuition ledger (at total students) |
| 2 | **6,340** | Installment rows = 1,585 × 4 |
| 3 | **₱43,816,352.00** | Total assessed (parents = installments, tugma) |
| 4 | **₱32,118,669.00** | Total paid (parents = installments, tugma) |
| 5 | **4** | Exam periods: Prelim, Midterm, Semi-Final, Finals (25% each) |
| 6 | **550** | Students na may open na past-due balance (blocked permit) |
| 7 | **4,715** | Risk scores = 1,585 × 3 grading periods |
| 8 | **0–40 / 41–75 / 76–100** | Bands: Low / Moderate / High |
| 9 | **+5 / +10 / +15** | Max AI impact ng Partial / Unpaid / Overdue |
| 10 | **242** | Automated tests na pumapasa |

---

## FOLLOW-UP ANSWERS (kapag may tanong)

**"Bakit marami ang High?"**
"Dalawang dahilan po: ang High band ay nagsisimula sa 76, at ang dataset namin ay **seeded** para sa
testing — sadyang may at-risk cases. **Configurable** po ang thresholds ng admin, kaya kapag
nag-adjust ang school ng policy, bababa o tataas ang bilang nang hindi binabago ang code."

**"AI ba ang nagsasabi kung Low, Moderate o High?"**
"Hindi po fully. Ang AI ay **score lamang (0–100)** at risk factors. Ang **level** ay galing sa
**deterministic bands** sa database — kaya hindi siya black box para sa classification."

**"Bakit Semi-Final ang payment pero Prelim/Midterm/Finals ang grading?"**
"Magkaiba po talaga: ang **payment periods** ay **billing milestones** ng school (apat), habang ang
**academic calendar** ay may **tatlong grading periods**. Hindi po namin hinahalo — hindi
ginagalaw ng payment ang grades at attendance computation."

**"Paano n'yo nase-sure na walang double counting?"**
"May **unique constraint** po ang installment sa `payment_id + installment_period`, at kapag
ni-rerun ang risk scoring, **delete-then-insert** kami per period — hindi nagdu-duplicate."

**"Ano ang ginagawa ng finance sa risk?"**
"Contributing factor lang po: maximum **+15** sa 0–100. Hindi siya pwedeng mag-isa na mag-flag ng
High — kailangan pa ring may academic na basehan, maliban kung seryoso talaga ang overdue."

**"Ano ang nangyari sa lumang records?"**
"Buong-buo po — **hindi namin ni-rewrite**. Ang installment ay **galing** sa parent ledger, kaya
eksaktong tugma ang totals, at may **backfill command** na may `--dry-run` para ma-verify bago
i-apply."

---

## DEMO SEQUENCE (kung papakitaan ng system)

1. **Admin → Payments** → i-record ang isang bayad sa **isang installment period** (ipakita ang
   audit trail sa payment history).
2. **Student → Payments** → ipakita ang **apat na badge** at kung alin ang Overdue/blocked.
3. **Guidance Counselor → Case** → ipakita ang **financial context** sa case record.
4. **Academic Head → Risk Scoring** → i-run ang block scoring (ipakita ang score, level, factors,
   at kung paano naka-derive ang level sa band).
5. **Academic Head → Escalation** → ipakita ang case na may kasamang financial basis pataas sa
   Guidance.

