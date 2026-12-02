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
            </div>
        </form>

        <div v-if="error" class="alert alert-danger" role="alert">{{ error }}</div>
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
                    </tr>
                    <tr v-for="shift in employee.shifts" :key="employee.user_id + shift.start">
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
                            <span v-if="shift.needs_review" class="badge badge-warning">{{ m.report.needsReview }}</span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </template>
    </div>
</template>

<script>
    // Admin hours report. All hours are computed by the server; this only
    // renders them. Times are shown as recorded (report timezone).
    import { dateOf, errorMessage, hours, resolveMessages, timeOf, url } from '../support';

    function today() {
        const now = new Date();
        const pad = (n) => (n < 10 ? '0' : '') + n;
        return now.getFullYear() + '-' + pad(now.getMonth() + 1) + '-' + pad(now.getDate());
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
            },
        },
    };
</script>
