<template>
    <div class="time-clock-report">
        <h4>{{ m.report.title }}</h4>

        <form class="form-row align-items-end" @submit.prevent="load">
            <div class="form-group col-sm-3">
                <label for="timeClockReportStart">{{ m.report.start }}</label>
                <input id="timeClockReportStart" v-model="start" type="date" class="form-control" required>
            </div>
            <div class="form-group col-sm-3">
                <label for="timeClockReportEnd">{{ m.report.end }}</label>
                <input id="timeClockReportEnd" v-model="end" type="date" class="form-control" required>
            </div>
            <div class="form-group col-sm-3">
                <label for="timeClockReportEmployee">{{ m.report.employee }}</label>
                <select id="timeClockReportEmployee" v-model="userId" class="form-control">
                    <option value="">{{ m.report.allEmployees }}</option>
                    <option v-for="employee in employees" :key="employee.user_id" :value="employee.user_id">
                        {{ employee.name || employee.employee_code }} ({{ employee.employee_code }})
                    </option>
                </select>
            </div>
            <div class="form-group col-sm-3">
                <button type="submit" class="btn btn-primary" :disabled="loading">{{ m.report.search }}</button>
                <a class="btn btn-outline-success" :class="{ disabled: !start || !end }" :href="exportUrl">
                    {{ m.report.export }}
                </a>
                <button type="button" class="btn btn-outline-secondary" @click="toggleAudit">
                    {{ showAudit ? m.corrections.hideLog : m.corrections.showLog }}
                </button>
            </div>
        </form>

        <div v-if="error" class="alert alert-danger" role="alert">{{ error }}</div>
        <div v-if="notice" class="alert alert-success" role="status">{{ notice }}</div>

        <!-- Corrections log (audit): who, when, what, why. Newest first. -->
        <div v-if="showAudit" class="mb-3">
            <h5>{{ m.corrections.logTitle }}</h5>
            <p v-if="auditLoading" class="text-muted">{{ m.common.loading }}</p>
            <p v-else-if="!audit.length" class="text-muted">{{ m.corrections.logEmpty }}</p>
            <table v-else class="table table-sm table-striped">
                <thead>
                    <tr>
                        <th>{{ m.corrections.when }}</th>
                        <th>{{ m.report.employee }}</th>
                        <th>{{ m.corrections.action }}</th>
                        <th>{{ m.corrections.punch }}</th>
                        <th>{{ m.corrections.logReason }}</th>
                        <th>{{ m.corrections.author }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="entry in audit" :key="entry.id">
                        <td>{{ dateOf(entry.created_at) }} {{ timeOf(entry.created_at) }}</td>
                        <td>{{ entry.employee || m.common.none }}</td>
                        <td>{{ actionLabel(entry.action) }}</td>
                        <td>
                            <template v-if="entry.target">
                                {{ typeLabel(entry.target.type) }} {{ dateOf(entry.target.occurred_at) }} {{ timeOf(entry.target.occurred_at) }}
                            </template>
                            <template v-if="entry.occurred_at">
                                <span v-if="entry.target">→</span>
                                {{ entry.type ? typeLabel(entry.type) : '' }} {{ dateOf(entry.occurred_at) }} {{ timeOf(entry.occurred_at) }}
                            </template>
                        </td>
                        <td>{{ entry.reason }}</td>
                        <td>{{ entry.author || m.common.none }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <p v-if="loading" class="text-muted">{{ m.common.loading }}</p>

        <template v-else-if="report">
            <p v-if="!report.employees.length" class="text-muted">{{ m.report.empty }}</p>

            <table v-else class="table table-sm table-bordered">
                <thead>
                    <tr>
                        <th>{{ m.report.date }}</th>
                        <th>{{ m.report.in }}</th>
                        <th>{{ m.report.out }}</th>
                        <th class="text-right">{{ m.report.hours }}</th>
                        <th></th>
                        <th></th>
                    </tr>
                </thead>
                <tbody v-for="employee in report.employees" :key="employee.user_id">
                    <tr class="table-active">
                        <th colspan="3">
                            {{ employee.name || m.common.none }}
                            <small v-if="employee.employee_code" class="text-muted">
                                {{ m.report.code }}: {{ employee.employee_code }}
                            </small>
                        </th>
                        <th class="text-right">{{ m.report.total }}: {{ hours(employee.total_minutes) }}</th>
                        <th></th>
                        <th>
                            <button type="button" class="btn btn-sm btn-link" @click="openForm(employee, null, null, 'add_shift')">
                                {{ m.corrections.addShift }}
                            </button>
                        </th>
                    </tr>
                    <template v-for="shift in employee.shifts">
                        <tr :key="employee.user_id + shift.start">
                            <td>{{ dateOf(shift.start) }}</td>
                            <td>{{ timeOf(shift.start) }}</td>
                            <td>
                                <template v-if="shift.end">
                                    {{ timeOf(shift.end) }}
                                    <small v-if="dateOf(shift.end) !== dateOf(shift.start)" class="text-muted">
                                        ({{ dateOf(shift.end) }})
                                    </small>
                                </template>
                                <span v-else class="text-muted">{{ m.report.open }}</span>
                            </td>
                            <td class="text-right">{{ hours(shift.minutes) }}</td>
                            <td>
                                <span v-if="shift.needs_review" class="badge badge-warning" :title="reasonsOf(shift)">{{ m.report.needsReview }}</span>
                                <span v-if="shift.adjusted" class="badge badge-info">{{ m.corrections.adjusted }}</span>
                            </td>
                            <td>
                                <button type="button" class="btn btn-sm btn-link" @click="toggle(employee, shift)">
                                    {{ m.corrections.details }}
                                </button>
                            </td>
                        </tr>
                        <tr v-if="expanded === keyOf(employee, shift)" :key="employee.user_id + shift.start + '-details'">
                            <td colspan="6">
                                <p v-if="shift.review_reasons.length" class="small text-warning mb-1">{{ reasonsOf(shift) }}</p>

                                <table class="table table-sm mb-2">
                                    <tbody>
                                        <tr v-for="punch in shift.punches" :key="punchKey(punch)" :class="{ 'text-muted': punch.voided }">
                                            <td>{{ typeLabel(punch.type) }}</td>
                                            <td>
                                                <span :style="punch.voided ? 'text-decoration: line-through' : ''">
                                                    {{ dateOf(punch.effective_at) }} {{ timeOf(punch.effective_at) }}
                                                </span>
                                                <small v-if="punch.original_at && punch.original_at !== punch.effective_at" class="text-muted">
                                                    ({{ m.corrections.original }}: <s>{{ timeOf(punch.original_at) }}</s>)
                                                </small>
                                            </td>
                                            <td>
                                                <span v-if="punch.source === 'added'" class="badge badge-info">{{ m.corrections.added }}</span>
                                                <span v-if="punch.voided" class="badge badge-secondary">{{ m.corrections.voided }}</span>
                                                <span v-if="punch.needs_review" class="badge badge-warning">{{ m.report.needsReview }}</span>
                                            </td>
                                            <td class="text-right">
                                                <template v-if="!punch.voided && punch.source === 'original'">
                                                    <button type="button" class="btn btn-sm btn-outline-primary" @click="openForm(employee, shift, punch, 'retime')">{{ m.corrections.retime }}</button>
                                                    <button type="button" class="btn btn-sm btn-outline-danger" @click="openForm(employee, shift, punch, 'void')">{{ m.corrections.void }}</button>
                                                    <button v-if="punch.needs_review" type="button" class="btn btn-sm btn-outline-success" @click="openForm(employee, shift, punch, 'confirm')">{{ m.corrections.confirm }}</button>
                                                </template>
                                                <button v-else-if="!punch.voided" type="button" class="btn btn-sm btn-outline-danger" @click="openForm(employee, shift, punch, 'void')">{{ m.corrections.void }}</button>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>

                                <button type="button" class="btn btn-sm btn-outline-primary" @click="openForm(employee, shift, null, 'add')">{{ m.corrections.addPunch }}</button>
                                <button type="button" class="btn btn-sm btn-outline-danger" @click="openForm(employee, shift, null, 'void_shift')">{{ m.corrections.voidShift }}</button>

                                <ul v-if="shift.adjustments.length" class="small mt-2 mb-0">
                                    <li v-for="(adjustment, index) in shift.adjustments" :key="index">
                                        {{ actionLabel(adjustment.action) }}: {{ adjustment.reason }}
                                        — {{ adjustment.author || m.common.none }}, {{ dateOf(adjustment.created_at) }} {{ timeOf(adjustment.created_at) }}
                                    </li>
                                </ul>
                            </td>
                        </tr>
                    </template>

                    <!-- Correction form. All rules are enforced by the server. -->
                    <tr v-if="form && form.userId === employee.user_id" :key="employee.user_id + '-form'">
                        <td colspan="6">
                            <form @submit.prevent="submit">
                                <h6>{{ formTitle }}</h6>
                                <div class="form-row">
                                    <div v-if="form.mode === 'add'" class="form-group col-sm-3">
                                        <label for="timeClockCorrectionType">{{ m.corrections.type }}</label>
                                        <select id="timeClockCorrectionType" v-model="form.type" class="form-control" required>
                                            <option value="in">{{ m.report.in }}</option>
                                            <option value="out">{{ m.report.out }}</option>
                                        </select>
                                    </div>
                                    <div v-if="needsTime" class="form-group col-sm-4">
                                        <label for="timeClockCorrectionTime">{{ form.mode === 'add_shift' ? m.report.in : m.corrections.time }}</label>
                                        <input id="timeClockCorrectionTime" v-model="form.occurredAt" type="datetime-local" class="form-control" required>
                                    </div>
                                    <div v-if="form.mode === 'add_shift'" class="form-group col-sm-4">
                                        <label for="timeClockCorrectionOut">{{ m.report.out }}</label>
                                        <input id="timeClockCorrectionOut" v-model="form.outAt" type="datetime-local" class="form-control" required>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label for="timeClockCorrectionReason">{{ m.corrections.reason }}</label>
                                    <textarea id="timeClockCorrectionReason" v-model="form.reason" class="form-control" rows="2" maxlength="500" required></textarea>
                                </div>
                                <button type="submit" class="btn btn-primary btn-sm" :disabled="saving">{{ m.common.save }}</button>
                                <button type="button" class="btn btn-link btn-sm" @click="form = null">{{ m.common.cancel }}</button>
                            </form>
                        </td>
                    </tr>
                </tbody>
            </table>
        </template>
    </div>
</template>

<script>
    // Admin hours report with audited corrections. All hours and every
    // correction rule live on the server; this only renders and submits.
    // Times are shown as recorded (report timezone).
    import { dateOf, errorMessage, flash, hours, resolveMessages, timeOf, url } from '../support';

    function today() {
        const now = new Date();
        const pad = (n) => (n < 10 ? '0' : '') + n;
        return now.getFullYear() + '-' + pad(now.getMonth() + 1) + '-' + pad(now.getDate());
    }

    // "YYYY-MM-DDTHH:MM" (datetime-local) from a server ISO string.
    function localInput(iso) {
        return iso ? String(iso).substr(0, 16) : '';
    }

    export default {
        props: {
            prefix: { type: String, default: '/time-clock' },
            messages: { type: Object, default: () => ({}) },
        },

        data() {
            // The browser date only pre-fills the filter; it never affects data.
            return {
                start: today().substr(0, 8) + '01',
                end: today(),
                userId: '',
                employees: [],
                report: null,
                loading: false,
                error: null,
                notice: null,
                expanded: null,
                form: null,
                saving: false,
                showAudit: false,
                audit: [],
                auditLoading: false,
            };
        },

        computed: {
            m() {
                return resolveMessages(this.messages);
            },
            query() {
                const params = { start: this.start, end: this.end };
                if (this.userId !== '') {
                    params.user_id = this.userId;
                }
                return Object.keys(params)
                    .map((key) => encodeURIComponent(key) + '=' + encodeURIComponent(params[key]))
                    .join('&');
            },
            exportUrl() {
                return url(this.prefix, 'report/export') + '?' + this.query;
            },
            needsTime() {
                return this.form && ['add', 'retime', 'add_shift'].indexOf(this.form.mode) !== -1;
            },
            formTitle() {
                const titles = {
                    add: this.m.corrections.addPunch,
                    add_shift: this.m.corrections.addShift,
                    retime: this.m.corrections.retime,
                    void: this.m.corrections.void,
                    void_shift: this.m.corrections.voidShift,
                    confirm: this.m.corrections.confirm,
                };
                return this.form ? titles[this.form.mode] + ' — ' + this.form.employeeName : '';
            },
        },

        mounted() {
            axios.get(url(this.prefix, 'credentials'))
                .then(({ data }) => { this.employees = data.credentials; })
                .catch(() => { this.employees = []; });
            this.load();
        },

        methods: {
            dateOf,
            timeOf,
            hours,

            load() {
                this.loading = true;
                this.error = null;
                axios.get(url(this.prefix, 'report') + '?' + this.query)
                    .then(({ data }) => { this.report = data; })
                    .catch((error) => {
                        this.report = null;
                        this.error = errorMessage(error, this.m);
                    })
                    .then(() => { this.loading = false; });
                if (this.showAudit) {
                    this.loadAudit();
                }
            },

            loadAudit() {
                this.auditLoading = true;
                axios.get(url(this.prefix, 'adjustments') + '?' + this.query)
                    .then(({ data }) => { this.audit = data.adjustments; })
                    .catch((error) => {
                        this.audit = [];
                        this.error = errorMessage(error, this.m);
                    })
                    .then(() => { this.auditLoading = false; });
            },

            toggleAudit() {
                this.showAudit = !this.showAudit;
                if (this.showAudit) {
                    this.loadAudit();
                }
            },

            keyOf(employee, shift) {
                return employee.user_id + '|' + shift.start;
            },

            toggle(employee, shift) {
                const key = this.keyOf(employee, shift);
                this.expanded = this.expanded === key ? null : key;
            },

            punchKey(punch) {
                return punch.punch_event_id ? 'e' + punch.punch_event_id : 'a' + punch.adjustment_id;
            },

            typeLabel(type) {
                return type === 'in' ? this.m.report.in : this.m.report.out;
            },

            actionLabel(action) {
                return this.m.corrections.actions[action] || action;
            },

            reasonsOf(shift) {
                return (shift.review_reasons || [])
                    .map((reason) => this.m.corrections.reviewReasons[reason] || reason)
                    .join(', ');
            },

            openForm(employee, shift, punch, mode) {
                this.notice = null;
                this.error = null;
                this.form = {
                    mode,
                    userId: employee.user_id,
                    employeeName: employee.name || employee.employee_code || '',
                    shift,
                    punch,
                    type: shift && shift.end === null ? 'out' : 'in',
                    occurredAt: punch ? localInput(punch.effective_at) : (shift ? localInput(shift.end || shift.start) : ''),
                    outAt: '',
                    reason: '',
                };
            },

            // Builds the request body; a shift-wide action is one atomic batch.
            body() {
                const f = this.form;
                const base = { user_id: f.userId, reason: f.reason };
                const target = (punch) => (punch.source === 'added'
                    ? { action: 'void', adjustment_id: punch.adjustment_id }
                    : { action: 'void', punch_event_id: punch.punch_event_id });

                switch (f.mode) {
                    case 'add':
                        return Object.assign(base, { action: 'add', type: f.type, occurred_at: f.occurredAt });
                    case 'add_shift':
                        return Object.assign(base, { corrections: [
                            { action: 'add', type: 'in', occurred_at: f.occurredAt },
                            { action: 'add', type: 'out', occurred_at: f.outAt },
                        ] });
                    case 'retime':
                        return Object.assign(base, { action: 'retime', punch_event_id: f.punch.punch_event_id, occurred_at: f.occurredAt });
                    case 'confirm':
                        return Object.assign(base, { action: 'confirm', punch_event_id: f.punch.punch_event_id });
                    case 'void':
                        return Object.assign(base, target(f.punch));
                    default: // void_shift
                        return Object.assign(base, {
                            corrections: f.shift.punches.filter((punch) => !punch.voided).map(target),
                        });
                }
            },

            submit() {
                this.saving = true;
                this.error = null;
                axios.post(url(this.prefix, 'adjustments'), this.body())
                    .then(() => {
                        this.form = null;
                        if (!flash(this.m.corrections.saved)) {
                            this.notice = this.m.corrections.saved;
                        }
                        this.load();
                    })
                    .catch((error) => { this.error = errorMessage(error, this.m); })
                    .then(() => { this.saving = false; });
            },
        },
    };
</script>
