// Small helpers shared by the time-clock components. No dependencies beyond
// the global `axios` the consumer app already provides.
import defaults from './messages/en';

function isObject(value) {
    return value !== null && typeof value === 'object' && !Array.isArray(value);
}

function merge(base, override) {
    const result = Object.assign({}, base);
    Object.keys(override || {}).forEach((key) => {
        result[key] = isObject(base[key]) && isObject(override[key])
            ? merge(base[key], override[key])
            : override[key];
    });
    return result;
}

// Defaults < window.timeClockMessages < `messages` prop.
export function resolveMessages(override) {
    const global = typeof window !== 'undefined' ? window.timeClockMessages : null;
    return merge(merge(defaults, global || {}), override || {});
}

// Replaces {placeholders} in a message.
export function format(message, values) {
    return String(message).replace(/\{(\w+)\}/g, (match, key) => (
        values && values[key] !== undefined ? values[key] : match
    ));
}

// Joins the route prefix and a path: url('/time-clock', 'device').
export function url(prefix, path) {
    return String(prefix).replace(/\/+$/, '') + '/' + path;
}

// Human message for an axios error. A configured message for the error
// `code` wins, then the server's (translated) message, then a generic one.
export function errorMessage(error, messages) {
    const response = error && error.response;
    if (!response) {
        return messages.errors.network;
    }

    const data = response.data || {};
    if (data.code && messages.errors[data.code]) {
        return messages.errors[data.code];
    }
    if (data.errors) {
        const first = Object.keys(data.errors)[0];
        if (first && data.errors[first].length) {
            return data.errors[first][0];
        }
    }
    if (data.message) {
        return data.message;
    }
    return response.status === 403 ? messages.errors.forbidden : messages.errors.generic;
}

// Uses the app's `window.flash(message, level)` when present.
export function flash(message, level) {
    if (typeof window !== 'undefined' && typeof window.flash === 'function') {
        window.flash(message, level || 'success');
        return true;
    }
    return false;
}

// "HH:MM" from an ISO 8601 string, as recorded by the server (no browser
// timezone conversion).
export function timeOf(iso) {
    return iso ? String(iso).substr(11, 5) : '';
}

export function dateOf(iso) {
    return iso ? String(iso).substr(0, 10) : '';
}

export function hours(minutes) {
    return minutes === null || minutes === undefined ? '' : (minutes / 60).toFixed(2);
}
