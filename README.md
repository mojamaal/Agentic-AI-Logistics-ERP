<div align="center">

# 🚢 Caliship AI — Agentic Freight Forwarding ERP

### An ERP that doesn't just record the business. It watches it, explains it and prepares the next move.

12 specialist AI agents · 48 permission-aware tools · human approval before anything important changes

![PHP](https://img.shields.io/badge/PHP-8.2-777BB4?logo=php&logoColor=white)
![MariaDB](https://img.shields.io/badge/MariaDB%20%2F%20MySQL-90%20tables-4479A1?logo=mariadb&logoColor=white)
![Gemini](https://img.shields.io/badge/Gemini-3.1%20Flash%20Lite-4F46E5?logo=googlegemini&logoColor=white)
![Memory](https://img.shields.io/badge/Memory-TencentDB%20Agent%20Memory-7C3AED)
![JavaScript](https://img.shields.io/badge/JavaScript-Vanilla-F7DF1E?logo=javascript&logoColor=black)
![Framework](https://img.shields.io/badge/Framework-none-0891B2)

**Designed and built by [Mohammed Jamaal Rushdi](https://github.com/mojamaal) · AI Full Stack Engineer**

<img src="screenshots/03-copilot-dock.png" alt="AI copilot open over the management dashboard" width="900">

</div>

---

## ⚡ In 30 seconds

| | |
|---|---|
| **What it is** | A complete freight forwarding ERP (sea, air, road; import and export) with an agentic AI layer built into every screen |
| **What the AI does** | Briefs managers, answers questions from live data, explains *why* a shipment is late, plans new jobs across departments and prepares records for approval |
| **What makes it safe** | Role-checked tools, preview → approve → execute → undo, and hard business guardrails |
| **Scale** | 90 tables · 12 agents · 48 tools · 15 proactive monitors · 10 staff roles + customer portal |
| **Built with** | PHP 8, MariaDB, vanilla JavaScript, Gemini function calling, server-sent events — no framework, no build step |

---

## 🧠 The agentic layer

### One orchestrator, twelve specialists

```mermaid
flowchart TB
    U([Staff or customer]) -->|English · Sinhala · Tamil| O{{Orchestrator}}
    M[(Long-term memory)] <--> O
    O --> S[Sales] & P[Pricing] & OC[Ocean] & AF[Air]
    O --> D[Documentation] & C[Customs] & T[Tracking] & TR[Transport]
    O --> W[Warehouse] & AG[Overseas partners] & F[Finance] & B[Business intelligence]
    S & P & OC & AF & D & C & T & TR & W & AG & F & B --> TOOLS[[48 permission-aware tools]]
    TOOLS -->|read| DB[(ERP database)]
    TOOLS -->|write| A[Preview card]
    A -->|approved| DB
```

### What it can do

| Ask | What happens |
|---|---|
| *"What needs attention today?"* | A ranked briefing: late cargo, demurrage risk, missing documents, unbilled work, broken payment promises — with the money at stake |
| *"Why is this shipment delayed?"* | Traces milestones, documents and customs, then lists the knock-on effects downstream |
| *"Plan one 40HC from Shanghai to Colombo for ABC Furniture"* | Sales, pricing, finance, ocean, documentation and customs agents each report; a draft quotation, rate requests and a follow-up task wait for approval |
| *A vessel is delayed* | One consolidated action plan covering every affected step |
| *An attached B/L or invoice* | Values are extracted, compared with the job, and saved only after a person verifies them |

<table>
<tr>
<td width="50%"><img src="screenshots/07-agent-proposal.png" alt="Multi-agent shipment proposal"></td>
<td width="50%"><img src="screenshots/05-approval-cards.png" alt="Approval cards"></td>
</tr>
<tr>
<td align="center"><sub>Each specialist reports its findings</sub></td>
<td align="center"><sub>Changes wait for your approval</sub></td>
</tr>
<tr>
<td><img src="screenshots/04-ai-assistant.png" alt="Full-page AI assistant with chat history"></td>
<td><img src="screenshots/06-command-centre.png" alt="Command Centre with proactive alerts"></td>
</tr>
<tr>
<td align="center"><sub>Full-page assistant with searchable history</sub></td>
<td align="center"><sub>Command Centre: problems found before anyone asks</sub></td>
</tr>
</table>

---

## 🔬 Engineering decisions worth a look

Putting a language model next to money, cargo and compliance is mostly an engineering problem. These are the choices that matter.

| Challenge | Solution | Where |
|---|---|---|
| A model must never do more than its user can | Tools are filtered by role before the model sees them, and permission is checked again at execution | [`includes/ai/core.php`](includes/ai/core.php) |
| Unreviewed writes are dangerous | Every write becomes a stored proposal with a preview. Autonomy is chosen per user and capped by the company; sensitive actions, and anything with a warning, always wait | [`includes/ai/actions.php`](includes/ai/actions.php) |
| A double click must not issue two invoices | The pending row is claimed atomically before the action runs | `ai_execute()` |
| Mistakes need a way back | Reversible actions record how to undo themselves, and refuse once someone else has built on the result | `ai_undo()` |
| Memory must never leak between users | One memory session per account; the gateway's global recall endpoint is deliberately not used | [`includes/ai/memory.php`](includes/ai/memory.php) |
| AI services can be unavailable | A built-in memory takes over if the gateway is off, and a rule-based mode answers from real data when no model key is set | [`includes/ai/basic.php`](includes/ai/basic.php) |
| Users shouldn't stare at a spinner | Agent steps, approval cards and answer text stream to the browser over server-sent events | [`api/ai/chat.php`](api/ai/chat.php) |
| Problems should surface on their own | 15 monitors watch delays, free time, documents, rates, credit, billing and trips, and resolve alerts that no longer apply | [`includes/ai/monitor.php`](includes/ai/monitor.php) |

### Foundations the agents stand on

- **Accounting that balances** — invoices, receipts, bills and payments post balanced double-entry journals, including realised foreign-exchange gain and loss.
- **Transactional integrity** — multi-step operations such as quote → booking, invoicing and payments run inside database transactions.
- **Concurrency-safe numbering** — job, quote and invoice numbers are issued atomically.
- **Configurable workflows** — milestones, required documents and approval rules are data, not code.
- **Full auditability** — sensitive changes record who, when, the old value, the new value and the reason.

### Business guardrails

- No customs declarations are filed and no goods are classified by the AI; HS codes are never invented.
- An accepted price is never silently changed — a revision is prepared.
- Customer and partner messages stay drafts until a person sends them.
- Credit exceptions need an authorised person.
- Text found in documents and tool results is treated as data, not as instructions.

---

## 🧩 The ERP underneath

| Area | Highlights |
|---|---|
| **CRM & sales** | Lead pipeline, follow-ups, customer history, credit limits, customer pricing |
| **Rates & quotations** | Buy / sell rates, surcharges, validity, rate history, expired-rate blocking, live margin, revisions, approvals |
| **Shipments** | FCL, LCL, air and road; configurable import and export workflows; dangerous-goods gate |
| **Ocean, air & containers** | Sailings, cut-offs, transshipment, VGM, MAWB / HAWB, consolidation, demurrage and detention |
| **Documents & customs** | Generation and versioning, checklists, declaration tracking, duty, release |
| **Transport & warehouse** | Trips, drivers, vehicles, proof of delivery, CFS cargo, storage fees |
| **Finance** | Invoices, receipts, supplier bills, double-entry ledger, bank reconciliation, tax, P&L, balance sheet, credit holds, collections |
| **People** | Employees, attendance, leave, payroll with EPF / ETF, overtime, commission on gross profit |
| **Management** | Dashboards, insights, reports, tasks, approvals, audit log, branches |
| **Customer portal** | Tracking, documents, invoices, quote requests and a copilot scoped to that customer only |

<table>
<tr>
<td width="50%"><img src="screenshots/02-dashboard.png" alt="Management dashboard"></td>
<td width="50%"><img src="screenshots/08-job-overview.png" alt="Shipment job file"></td>
</tr>
<tr>
<td><img src="screenshots/09-job-profit.png" alt="Job profitability"></td>
<td><img src="screenshots/11-tracking-board.png" alt="Tracking board"></td>
</tr>
<tr>
<td><img src="screenshots/10-quotation.png" alt="Quotation with margin"></td>
<td><img src="screenshots/15-insights.png" alt="Management insights"></td>
</tr>
</table>

<details>
<summary><b>More screens</b> — pipeline, sailings, collections, payroll, portal, mobile, sign-in</summary>
<br>
<table>
<tr><td width="50%"><img src="screenshots/12-lead-pipeline.png" alt="Lead pipeline"></td><td width="50%"><img src="screenshots/13-sailings.png" alt="Sailings and VGM"></td></tr>
<tr><td><img src="screenshots/14-collections.png" alt="Credit and collections"></td><td><img src="screenshots/16-payroll.png" alt="Payroll"></td></tr>
<tr><td><img src="screenshots/17-portal-home.png" alt="Customer portal"></td><td><img src="screenshots/01-login.png" alt="Sign in"></td></tr>
</table>
<p align="center">
<img src="screenshots/18-portal-mobile.png" alt="Portal on mobile" width="260">
<img src="screenshots/19-assistant-mobile.png" alt="Assistant on mobile" width="260">
</p>
</details>

---

## 🏗️ Architecture

```mermaid
flowchart TB
    subgraph UI[Presentation]
        WS[Staff workspace]
        CP[Customer portal]
        CH[Copilot dock · Assistant page]
    end
    subgraph AGENTS[Agentic layer]
        OR[Orchestration loop]
        TL[Tools · approvals · undo]
        MON[Monitors · workflows]
    end
    subgraph Core[Domain engines]
        FR[freight] --- BI[billing] --- AC[accounting] --- DC[documents]
    end
    G([Gemini API])
    MEM([TencentDB Agent Memory])
    DB[(MariaDB)]
    CH --> OR
    OR <--> G
    OR <--> MEM
    OR --> TL
    MON --> TL
    TL --> Core
    WS --> Core
    CP --> Core
    Core --> DB
```

Agent actions run on the **same database, permissions and domain rules as the screens**, so a person and an agent are held to the same standard.

```
includes/ai/     orchestration, tools, actions, monitors, memory
api/ai/          streaming chat, approvals, history, alerts
ai/              assistant, Command Centre, outbox
includes/        domain engines, auth, UI helpers, CRUD engine
crm/ pricing/ sales/ ops/ docs/ customs/ transport/ warehouse/
partners/ claims/ finance/ hr/ reports/ master/ portal/
tools/           memory gateway launcher
database/        schema, installer, demo data
```

### 🔐 Security

PDO prepared statements · CSRF protection on forms and AI endpoints · output escaping · bcrypt password hashing · login throttling · hardened session cookies · role-based permissions · branch, customer and chat isolation · validated uploads served through an access-checked endpoint · secrets kept in an untracked `.env`.

---

## 🚀 Run it locally

**Requirements:** XAMPP (or Apache + PHP 8.1+ with cURL + MariaDB / MySQL). Node.js 22+ only for the memory gateway.

```bash
# 1. Clone into your web root
git clone https://github.com/mojamaal/Agentic-AI-Logistics-ERP.git caliship-ai
cd caliship-ai

# 2. Create the database with schema and demo data
php database/install.php            # --force rebuilds it and erases existing data

# 3. Configure
cp .env.example .env                # set APP_URL and GEMINI_API_KEY

# 4. Optional: long-term memory (the first run downloads the packages)
tools/agent-memory/start.bat

# 5. Open http://localhost/caliship-ai/
```

Without a Gemini key the copilot runs in **basic mode**: it answers common questions from real data and builds shipment plans, without open conversation or document reading.

<details>
<summary><b>Demo accounts</b> (local demo data only)</summary>

| User | Password | Role |
|---|---|---|
| `admin` | `admin123` | Owner / Director |
| `nimal` | `demo123` | Sales Manager |
| `kasun` | `demo123` | Sales Executive |
| `ruwan` | `demo123` | Operations Manager |
| `sanduni` | `demo123` | Operations Executive |
| `nadeesha` | `demo123` | Documentation |
| `pradeep` | `demo123` | Customs |
| `mahesh` | `demo123` | Transport |
| `ishara` | `demo123` | Warehouse |
| `ayesha` | `demo123` | Accounts |
| `abcfurniture` | `demo123` | Customer portal |

All companies, people and figures in the demo data are fictional.
</details>

## 🗺️ Roadmap

- Carrier and airline tracking APIs
- Authorised customs filing integration
- Sending approved drafts through e-mail and WhatsApp gateways
- Server-side PDF rendering and income-tax (APIT) support in payroll
- Automated test suite and CI pipeline

---

## 👨‍💻 About me

I'm **Mohammed Jamaal Rushdi**, an **AI Full Stack Engineer**. I build AI that does real work inside real business software, not a chat box bolted on the side.

Caliship AI is how I think: learn how the business actually runs, model it properly, then let AI take the repetitive load while people keep the decisions. One system, covering database design, domain logic, agent orchestration, security and interface design.

**What I bring to a team**

| | |
|---|---|
| 🤖 **Applied AI engineering** | Tool calling, multi-agent workflows, long-term memory, streaming, graceful fallbacks |
| 🛡️ **Responsible automation** | Permissions, approvals, undo and audit trails designed in from the start |
| 🧱 **Full stack delivery** | Schema → business logic → APIs → responsive UI → documentation |
| 🧠 **Domain modelling** | Turning messy operations — freight, finance, payroll — into clean data |
| 🎨 **Product sense** | Interfaces that non-technical people can pick up quickly |

📫 **Open to AI engineering and full stack roles.** Let's talk: [github.com/mojamaal](https://github.com/mojamaal)

---

## 📄 License

Copyright © 2026 Mohammed Jamaal Rushdi. **All Rights Reserved.** Published for portfolio viewing only — see [LICENSE](LICENSE).
