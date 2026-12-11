"use strict";

const test = require("node:test");
const assert = require("node:assert");
const {runScript} = require("./fakedom");

// the source file and the minified file (which is the one loaded on the frontend) must behave the same
for (const file of ["frontendloginregister-frontend.js", "frontendloginregister-frontend.min.js"]) {

    test(file + ": removePreview() finds the preview of a field whose name contains 'remove'", () => {
        const win = runScript(file, (create) => {
            create("profile-form-remove_image-preview");
            create("profile-form-remove_image-remove", {checked: true});
        });
        const checkbox = win.document.getElementById("profile-form-remove_image-remove");

        win.FrontendLoginRegister.removePreview(checkbox);
        assert.strictEqual(win.document.getElementById("profile-form-remove_image-preview").style.display, "none");

        checkbox.checked = false;
        win.FrontendLoginRegister.removePreview(checkbox);
        assert.strictEqual(win.document.getElementById("profile-form-remove_image-preview").style.display, "block");
    });

    test(file + ": removePreview() does nothing for an id without the 'remove' ending", () => {
        const win = runScript(file, (create) => {
            create("profile-form-photo-check", {checked: true});
        });
        const checkbox = win.document.getElementById("profile-form-photo-check");

        win.FrontendLoginRegister.removePreview(checkbox);
        assert.strictEqual(checkbox.style.display, undefined);
    });

    test(file + ": removeImageTag() removes the preview of a field whose name contains 'clear'", () => {
        const win = runScript(file, (create) => {
            create("profile-form-clear_photo-preview");
            create("profile-form-clear_photo-image", {src: "blob:test"});
            create("profile-form-clear_photo-clear");
        });

        win.FrontendLoginRegister.removeImageTag(win.document.getElementById("profile-form-clear_photo-clear"));
        assert.strictEqual(win.document.getElementById("profile-form-clear_photo-image"), null);
    });

    test(file + ": removeImageTag() restores the original image", () => {
        const win = runScript(file, (create) => {
            create("register-form-photo-preview", {dataset: {oldsrc: "/site/assets/files/41/me.jpg"}});
            create("register-form-photo-image", {src: "blob:test"});
            create("register-form-photo-clear");
        });

        win.FrontendLoginRegister.removeImageTag(win.document.getElementById("register-form-photo-clear"));
        assert.strictEqual(win.document.getElementById("register-form-photo-image").src, "/site/assets/files/41/me.jpg");
    });

    test(file + ": the functions are only exposed in the FrontendLoginRegister namespace", () => {
        const win = runScript(file);

        assert.deepStrictEqual(
            Object.keys(win.FrontendLoginRegister).sort(),
            ["removeImageTag", "removePreview", "showPreview"]
        );
        for (const name of ["showPreview", "removePreview", "removeImageTag", "escapeHTML", "resetImagePreview"]) {
            assert.strictEqual(win[name], undefined, name + " must not be global");
        }
    });

    test(file + ": an existing FrontendLoginRegister object is extended, not replaced", () => {
        const win = runScript(file, null, {FrontendLoginRegister: {custom: 1}});

        assert.strictEqual(win.FrontendLoginRegister.custom, 1);
        assert.strictEqual(typeof win.FrontendLoginRegister.showPreview, "function");
    });
}
