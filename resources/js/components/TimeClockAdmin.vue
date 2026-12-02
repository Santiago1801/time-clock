<template>
    <div class="time-clock-admin">
        <div v-if="alert" :class="['alert', 'alert-' + alert.level]" role="alert">{{ alert.message }}</div>

        <!-- Devices -->
        <h4>{{ m.admin.devicesTitle }}</h4>

        <form class="form-inline mb-3" @submit.prevent="enroll">
            <label class="sr-only" for="timeClockDeviceName">{{ m.admin.deviceName }}</label>
            <input id="timeClockDeviceName" v-model.trim="newDeviceName" type="text" class="form-control mr-2"
                   maxlength="100" :placeholder="m.admin.deviceName">
            <button type="submit" class="btn btn-primary" :disabled="busy || !newDeviceName">
                {{ m.admin.enrollThisBrowser }}
            </button>
        </form>

        <p v-if="!devices.length" class="text-muted">{{ m.admin.noDevices }}</p>
        <table v-else class="table table-sm">
            <thead>
                <tr>
                    <th>{{ m.admin.name }}</th>
                    <th>{{ m.admin.lastUsed }}</th>
                    <th>{{ m.admin.status }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="device in devices" :key="device.id">
                    <td>
                        <input v-if="editing === device.id" v-model.trim="editName" type="text"
                               class="form-control form-control-sm" maxlength="100" @keyup.enter="rename(device)">
                        <template v-else>{{ device.name }}</template>
                        <span v-if="device.is_current" class="badge badge-info ml-1">{{ m.admin.thisBrowser }}</span>
                    </td>
                    <td>{{ stamp(device.last_used_at) }}</td>
                    <td>
                        <span v-if="device.revoked_at" class="badge badge-secondary">{{ m.admin.revoked }}</span>
                        <span v-else class="badge badge-success">{{ m.admin.active }}</span>
                    </td>
                    <td class="text-right text-nowrap">
                        <template v-if="editing === device.id">
                            <button class="btn btn-sm btn-primary" :disabled="busy || !editName" @click="rename(device)">
                                {{ m.common.save }}
                            </button>
                            <button class="btn btn-sm btn-link" @click="editing = null">{{ m.common.cancel }}</button>
                        </template>
                        <template v-else>
                            <button class="btn btn-sm btn-outline-secondary" :disabled="busy" @click="startRename(device)">
                                {{ m.admin.rename }}
                            </button>
                            <button v-if="!device.revoked_at" class="btn btn-sm btn-outline-danger" :disabled="busy"
                                    @click="revoke(device)">{{ m.admin.revoke }}</button>
                        </template>
                    </td>
                </tr>
            </tbody>
        </table>

        <!-- Credentials -->
        <h4 class="mt-4">{{ m.admin.credentialsTitle }}</h4>

        <div class="form-group">
            <label class="sr-only" for="timeClockEmployeeSearch">{{ m.admin.searchEmployee }}</label>
            <input id="timeClockEmployeeSearch" v-model="search" type="search" class="form-control"
                   maxlength="100" :placeholder="m.admin.searchEmployee" @input="searchSoon">
        </div>

        <ul v-if="results !== null" class="list-group mb-3">
            <li v-if="!results.length" class="list-group-item text-muted">{{ m.admin.noResults }}</li>
            <li v-for="employee in results" :key="employee.id"
                class="list-group-item d-flex justify-content-between align-items-center">
                <span>
                    {{ employee.name }}
                    <small v-if="employee.employee_code" class="text-muted">({{ employee.employee_code }})</small>
                </span>
                <button class="btn btn-sm btn-outline-primary" @click="select(employee)">{{ m.admin.select }}</button>
            </li>
        </ul>

        <form v-if="selected" class="form-row align-items-end mb-3" autocomplete="off" @submit.prevent="saveCredential">
            <div class="form-group col-sm-4">
                <label>{{ m.admin.selectedEmployee }}</label>
                <input type="text" class="form-control" :value="selected.name" readonly>
            </div>
            <div class="form-group col-sm-3">
                <label for="timeClockEmployeeCode">{{ m.admin.employeeCode }}</label>
                <input id="timeClockEmployeeCode" v-model.trim="code" type="text" class="form-control" maxlength="32">
            </div>
            <div class="form-group col-sm-3">
                <label for="timeClockNewPin">{{ m.admin.newPin }}</label>
                <input id="timeClockNewPin" v-model="pin" type="password" inputmode="numeric" pattern="[0-9]*"
                       class="form-control" maxlength="32" autocomplete="new-password">
            </div>
            <div class="form-group col-sm-2">
                <button type="submit" class="btn btn-primary" :disabled="busy || !code || !pin">
                    {{ m.admin.saveCredential }}
                </button>
            </div>
        </form>

        <p v-if="!credentials.length" class="text-muted">{{ m.admin.noCredentials }}</p>
        <table v-else class="table table-sm">
            <thead>
                <tr>
                    <th>{{ m.admin.name }}</th>
                    <th>{{ m.admin.code }}</th>
                    <th>{{ m.admin.failedAttempts }}</th>
                    <th>{{ m.admin.status }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="credential in credentials" :key="credential.user_id">
                    <td>{{ credential.name || m.common.none }}</td>
                    <td>{{ credential.employee_code }}</td>
                    <td>{{ credential.failed_attempts }}</td>
                    <td>
                        <span v-if="credential.locked" class="badge badge-danger">
                            {{ format(m.admin.locked, { time: stamp(credential.locked_until) }) }}
                        </span>
                        <span v-else class="badge badge-success">{{ m.admin.unlocked }}</span>
                    </td>
                    <td class="text-right">
                        <button v-if="credential.locked || credential.failed_attempts > 0"
                                class="btn btn-sm btn-outline-warning" :disabled="busy" @click="unlock(credential)">
                            {{ m.admin.unlock }}
                        </button>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>

<script>
    // Admin screen: enroll this browser as a kiosk, manage devices, assign
    // employee codes/PINs and unlock employees. All rules live on the server.
    import { dateOf, errorMessage, flash, format, resolveMessages, timeOf, url } from '../support';

    export default {
        props: {
            prefix: { type: String, default: '/time-clock' },
            messages: { type: Object, default: () => ({}) },
        },

        data() {
            return {
                devices: [],
                newDeviceName: '',
                editing: null,
                editName: '',
                credentials: [],
                search: '',
                results: null,
                searchTimer: null,
                selected: null,
                code: '',
                pin: '',
                busy: false,
                alert: null,
            };
        },

        computed: {
            m() {
                return resolveMessages(this.messages);
            },
        },

        mounted() {
            this.loadDevices();
            this.loadCredentials();
        },

        beforeDestroy() {
            clearTimeout(this.searchTimer);
        },

        methods: {
            format,

            stamp(iso) {
                return iso ? dateOf(iso) + ' ' + timeOf(iso) : this.m.common.none;
            },

            loadDevices() {
                return axios.get(url(this.prefix, 'devices'))
                    .then(({ data }) => { this.devices = data.devices; })
                    .catch(this.fail);
            },

            loadCredentials() {
                return axios.get(url(this.prefix, 'credentials'))
                    .then(({ data }) => { this.credentials = data.credentials; })
                    .catch(this.fail);
            },

            enroll() {
                this.run(axios.post(url(this.prefix, 'devices/enroll'), { name: this.newDeviceName }), () => {
                    this.newDeviceName = '';
                    this.notify(this.m.admin.enrolled);
                    return this.loadDevices();
                });
            },

            startRename(device) {
                this.editing = device.id;
                this.editName = device.name;
            },

            rename(device) {
                this.run(axios.patch(url(this.prefix, 'devices/' + device.id), { name: this.editName }), () => {
                    this.editing = null;
                    this.notify(this.m.admin.renamed);
                    return this.loadDevices();
                });
            },

            revoke(device) {
                if (!window.confirm(format(this.m.admin.confirmRevoke, { name: device.name }))) {
                    return;
                }
                this.run(axios.post(url(this.prefix, 'devices/' + device.id + '/revoke')), () => {
                    this.notify(this.m.admin.revokedDone);
                    return this.loadDevices();
                });
            },

            searchSoon() {
                clearTimeout(this.searchTimer);
                this.searchTimer = setTimeout(this.searchEmployees, 300);
            },

            searchEmployees() {
                if (this.search.trim() === '') {
                    this.results = null;
                    return;
                }
                axios.get(url(this.prefix, 'employees'), { params: { q: this.search.trim() } })
                    .then(({ data }) => { this.results = data.employees; })
                    .catch(this.fail);
            },

            select(employee) {
                this.selected = employee;
                this.code = employee.employee_code || '';
                this.pin = '';
                this.results = null;
                this.search = '';
            },

            saveCredential() {
                const request = axios.put(url(this.prefix, 'credentials/' + this.selected.id), {
                    employee_code: this.code,
                    pin: this.pin,
                });
                this.pin = ''; // never keep the PIN in memory longer than needed
                this.run(request, () => {
                    this.selected = null;
                    this.code = '';
                    this.notify(this.m.admin.credentialSaved);
                    return this.loadCredentials();
                });
            },

            unlock(credential) {
                this.run(axios.post(url(this.prefix, 'credentials/' + credential.user_id + '/unlock')), () => {
                    this.notify(this.m.admin.unlockedDone);
                    return this.loadCredentials();
                });
            },

            run(request, onSuccess) {
                this.busy = true;
                this.alert = null;
                request
                    .then(onSuccess)
                    .catch(this.fail)
                    .then(() => { this.busy = false; });
            },

            fail(error) {
                this.notify(errorMessage(error, this.m), 'danger');
            },

            notify(message, level) {
                if (!flash(message, level || 'success')) {
                    this.alert = { message, level: level || 'success' };
                }
            },
        },
    };
</script>
