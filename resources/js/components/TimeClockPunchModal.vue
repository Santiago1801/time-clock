<template>
    <div :id="modalId" class="modal fade" tabindex="-1" role="dialog" :aria-labelledby="modalId + 'Label'">
        <div class="modal-dialog modal-sm" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h4 :id="modalId + 'Label'" class="modal-title">{{ m.punch.title }}</h4>
                    <button type="button" class="close" data-dismiss="modal" :aria-label="m.common.close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>

                <div class="modal-body">
                    <p v-if="device === null" class="text-muted mb-0">{{ m.punch.checkingDevice }}</p>

                    <div v-else-if="!device.enrolled" class="alert alert-warning mb-0" role="alert">
                        <strong>{{ m.punch.notEnrolledTitle }}</strong>
                        <div>{{ m.punch.notEnrolledBody }}</div>
                    </div>

                    <form v-else autocomplete="off" @submit.prevent>
                        <p class="small text-muted">{{ m.punch.device }}: {{ device.name }}</p>

                        <div v-if="alert" :class="['alert', 'alert-' + alert.level]" role="alert">{{ alert.message }}</div>

                        <div class="form-group">
                            <label :for="modalId + 'Code'">{{ m.punch.employeeCode }}</label>
                            <input :id="modalId + 'Code'" ref="code" v-model.trim="employeeCode" type="text"
                                   class="form-control" maxlength="32" autocomplete="off" :disabled="busy">
                        </div>

                        <div class="form-group">
                            <label :for="modalId + 'Pin'">{{ m.punch.pin }}</label>
                            <input :id="modalId + 'Pin'" v-model="pin" type="password" inputmode="numeric"
                                   pattern="[0-9]*" class="form-control" maxlength="32" autocomplete="off"
                                   :disabled="busy">
                        </div>

                        <div class="d-flex">
                            <button type="button" class="btn btn-success flex-fill mr-2" :disabled="!canSubmit"
                                    @click="submit('in')">{{ m.punch.clockIn }}</button>
                            <button type="button" class="btn btn-danger flex-fill" :disabled="!canSubmit"
                                    @click="submit('out')">{{ m.punch.clockOut }}</button>
                        </div>
                    </form>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-link" data-dismiss="modal">{{ m.common.close }}</button>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
    // Kiosk punch. Sends only code, PIN and intent; the server stamps the time.
    // There are deliberately no date or time inputs.
    import { errorMessage, flash, format, resolveMessages, timeOf, url } from '../support';

    export default {
        props: {
            prefix: { type: String, default: '/time-clock' },
            messages: { type: Object, default: () => ({}) },
            modalId: { type: String, default: 'timeClockPunchModal' },
        },

        data() {
            return {
                device: null,
                employeeCode: '',
                pin: '',
                busy: false,
                alert: null,
            };
        },

        computed: {
            m() {
                return resolveMessages(this.messages);
            },
            canSubmit() {
                return !this.busy && this.employeeCode !== '' && this.pin !== '';
            },
        },

        mounted() {
            if (window.$) {
                window.$(this.$el).on('show.bs.modal', this.onOpen);
                window.$(this.$el).on('shown.bs.modal', this.focusCode);
                window.$(this.$el).on('hidden.bs.modal', this.reset);
            }
        },

        beforeDestroy() {
            if (window.$) {
                window.$(this.$el).off('show.bs.modal shown.bs.modal hidden.bs.modal');
            }
        },

        methods: {
            // Opens the modal programmatically: this.$refs.punch.open().
            open() {
                window.$(this.$el).modal('show');
            },

            onOpen() {
                this.reset();
                this.device = null;
                axios.get(url(this.prefix, 'device'))
                    .then(({ data }) => { this.device = data; })
                    .catch(() => { this.device = { enrolled: false }; });
            },

            focusCode() {
                if (this.$refs.code) {
                    this.$refs.code.focus();
                }
            },

            submit(type) {
                if (!this.canSubmit) {
                    return;
                }
                this.busy = true;
                this.alert = null;
                const body = { employee_code: this.employeeCode, pin: this.pin, type };

                axios.post(url(this.prefix, 'punch'), body)
                    .then(({ data }) => {
                        const text = format(type === 'in' ? this.m.punch.clockedIn : this.m.punch.clockedOut, {
                            name: (data.employee && data.employee.name) || '',
                            time: timeOf(data.occurred_at),
                        });
                        this.reset();
                        this.notify(text, 'success');
                    })
                    .catch((error) => {
                        const data = (error.response && error.response.data) || {};
                        if (data.code === 'device_not_enrolled') {
                            this.device = { enrolled: false };
                        }
                        this.notify(errorMessage(error, this.m), 'danger');
                    })
                    .then(() => {
                        this.pin = ''; // never keep the PIN after an attempt
                        this.busy = false;
                    });
            },

            notify(message, level) {
                if (!flash(message, level)) {
                    this.alert = { message, level };
                }
                this.$emit(level === 'success' ? 'punched' : 'failed', message);
            },

            reset() {
                this.employeeCode = '';
                this.pin = '';
                this.alert = null;
            },
        },
    };
</script>
