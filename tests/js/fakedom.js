/*
 * A very small fake DOM for testing the JavaScript files of this module with Node's own test
 * runner (node --test), without any npm dependency. Only the parts used by the scripts exist.
 */
"use strict";

const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

function createElement(id, props = {}) {
    const listeners = {};
    const element = {
        id: id,
        value: "",
        checked: false,
        textContent: "",
        src: "",
        name: "",
        style: {},
        dataset: {},
        removed: false,
        removeAttribute(attr) {
            if (attr === "style") {
                this.style = {};
            }
        },
        remove() {
            this.removed = true;
            delete elements[this.id];
        },
        addEventListener(type, fn) {
            (listeners[type] = listeners[type] || []).push(fn);
        },
        dispatch(type) {
            (listeners[type] || []).forEach((fn) => fn({target: element}));
        },
        ...props
    };
    elements[id] = element;
    return element;
}

let elements = {};

/**
 * Run a script of the assets folder inside a fresh fake browser environment
 * @param {string} file - file name inside assets/js
 * @param {function} setup - creates the elements before the script runs
 * @param {object} globals - additional global names (fe an existing namespace object)
 * @returns {object} the global object (window) of the script
 */
function runScript(file, setup, globals = {}) {
    elements = {};
    if (setup) {
        setup(createElement);
    }
    const document = {
        readyState: "complete",
        documentElement: {},
        getElementById: (id) => elements[id] || null,
        addEventListener() {
        },
        visibilityState: "visible"
    };
    const sandbox = {
        document,
        MutationObserver: class {
            observe() {
            }

            disconnect() {
            }
        },
        setTimeout: () => 0,
        clearTimeout() {
        },
        setInterval: () => 0,
        clearInterval() {
        },
        URL: {createObjectURL: () => "blob:test", revokeObjectURL() {
            }},
        location: {reload() {
            }},
        Date,
        Number,
        String,
        isNaN,
        parseInt,
        Math
    };
    Object.assign(sandbox, globals);
    sandbox.window = sandbox;
    const code = fs.readFileSync(path.join(__dirname, "..", "..", "assets", "js", file), "utf8");
    vm.runInNewContext(code, sandbox, {filename: file});
    sandbox.elements = () => elements;
    return sandbox;
}

module.exports = {runScript};
