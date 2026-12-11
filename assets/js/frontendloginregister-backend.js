/*
JavaScript file for FrontendLogin module backend
contains no JQuery - pure JavaScript
*/

/*
 * Everything is inside this function, so the script adds no global names at all (the backend
 * needs no functions which are called from outside).
 */
(function () {
    "use strict";

    /**
     * Show or hide an element
     * @param element
     * @param visible
     */
    function toggle(element, visible) {
        if (!element) {
            return;
        }
        element.removeAttribute("style");
        element.style.display = visible ? "inline-block" : "none";
    }

    /**
     * Get the number of days entered in an input field (0 if the field is missing or empty)
     * @param input
     * @returns {number}
     */
    function days(input) {
        if (!input) {
            return 0;
        }
        let value = Number(input.value);
        return (isNaN(value) || value < 0) ? 0 : value;
    }

    function init() {
        let delete_text = document.getElementById("input_delete_text");
        let days_to_delete = document.getElementById("days-to-delete");
        let delete_input = document.getElementById("Inputfield_input_delete");
        let remind_input = document.getElementById("Inputfield_input_remind");
        let remind_desc_text = document.getElementById("reminder-mail-text");

        /**
         * Update the texts below the reminder and the deletion input:
         * - the text "after the reminder mail has been sent" only if reminders are enabled
         * - the deletion hint only if the deletion is enabled (before, it was also shown with an
         *   empty number of days if the deletion was disabled when the page was loaded)
         * - the number of days until the deletion (reminder days + deletion days)
         */
        function update() {
            let remindDays = days(remind_input);
            let deleteDays = days(delete_input);
            toggle(remind_desc_text, remindDays > 0);
            toggle(delete_text, deleteDays > 0);
            if (days_to_delete && deleteDays > 0) {
                days_to_delete.textContent = String(remindDays + deleteDays);
            }
        }

        [remind_input, delete_input].forEach(function (input) {
            if (input) {
                input.addEventListener("change", update);
                input.addEventListener("input", update);
            }
        });

        update();
    }

    // addEventListener instead of document.onreadystatechange, which would replace (or be
    // replaced by) the handler of another script in the admin
    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", init);
    } else {
        init();
    }
})();
