"use strict";

const test = require("node:test");
const assert = require("node:assert");
const {runScript} = require("./fakedom");

function backend(remindDays, deleteDays) {
    return runScript("frontendloginregister-backend.js", (create) => {
        create("input_delete_text");
        create("days-to-delete");
        create("reminder-mail-text");
        create("Inputfield_input_delete", {value: String(deleteDays)});
        create("Inputfield_input_remind", {value: String(remindDays)});
    });
}

test("the deletion hint is hidden on page load if the deletion is disabled", () => {
    const win = backend(2, 0);

    assert.strictEqual(win.document.getElementById("input_delete_text").style.display, "none");
});

test("the deletion hint shows the sum of reminder and deletion days on page load", () => {
    const win = backend(2, 3);

    assert.strictEqual(win.document.getElementById("input_delete_text").style.display, "inline-block");
    assert.strictEqual(win.document.getElementById("days-to-delete").textContent, "5");
    assert.strictEqual(win.document.getElementById("reminder-mail-text").style.display, "inline-block");
});

test("the reminder text is hidden if reminders are disabled", () => {
    const win = backend(0, 3);

    assert.strictEqual(win.document.getElementById("reminder-mail-text").style.display, "none");
    assert.strictEqual(win.document.getElementById("days-to-delete").textContent, "3");
});

test("the texts are updated when a value changes", () => {
    const win = backend(0, 0);
    const deleteInput = win.document.getElementById("Inputfield_input_delete");

    deleteInput.value = "4";
    deleteInput.dispatch("input");
    assert.strictEqual(win.document.getElementById("input_delete_text").style.display, "inline-block");
    assert.strictEqual(win.document.getElementById("days-to-delete").textContent, "4");

    deleteInput.value = "0";
    deleteInput.dispatch("change");
    assert.strictEqual(win.document.getElementById("input_delete_text").style.display, "none");
});

test("the script does not replace document.onreadystatechange", () => {
    const win = backend(1, 1);

    assert.strictEqual(win.document.onreadystatechange, undefined);
    assert.strictEqual(win.onReady, undefined);
});

test("the script works without the input fields", () => {
    assert.doesNotThrow(() => runScript("frontendloginregister-backend.js"));
});

test("the script adds no global names", () => {
    const globals = Object.keys(runScript("frontendloginregister-backend.js"));
    for (const name of ["init", "update", "toggle", "days", "onReady", "calculation"]) {
        assert.ok(!globals.includes(name), name + " must not be global");
    }
});
