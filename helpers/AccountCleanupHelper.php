<?php

declare(strict_types=1);

namespace FrontendLoginRegister;

/*
 * Pure, wire()-free decision logic for the two LazyCron jobs of the module:
 * sending reminder mails to users who have not activated their account yet, and
 * deleting accounts that are still unverified after the configured period.
 *
 * The module class (FrontendLoginRegister::remindAccount() / deleteAccount()) still
 * owns the database lookups, the mail sending and the saving/deleting of users - this
 * class only answers "is it due now?", so the rules can be unit-tested without a
 * bootstrapped ProcessWire instance - see tests/Unit/AccountCleanupHelperTest.php.
 *
 * Created by Jürgen K.
 * https://github.com/juergenweb
 * File name: AccountCleanupHelper.php
 */
class AccountCleanupHelper
{
    /**
     * Number of seconds in one day
     */
    public const SECONDS_PER_DAY = 86400;

    /**
     * Check if a reminder mail should be sent to a not yet activated user now.
     * A reminder is sent only once: as soon as a reminder timestamp is stored, no further
     * reminder is due - independent of the deletion setting.
     * @param int $createdTimestamp - the registration date of the user (unix timestamp)
     * @param int $reminderSentTimestamp - the stored reminder date (unix timestamp), 0 if no reminder was sent yet
     * @param int $remindDays - the configured number of days (input_remind), 0 disables reminders
     * @param int|null $now - the current unix timestamp; defaults to time() - overridable for tests
     * @return bool
     */
    public static function isReminderDue(
        int $createdTimestamp,
        int $reminderSentTimestamp,
        int $remindDays,
        ?int $now = null
    ): bool {
        $now = $now ?? time();

        if ($remindDays <= 0) {
            return false; // reminders are disabled
        }
        if ($reminderSentTimestamp > 0) {
            return false; // the reminder has already been sent
        }

        return ($createdTimestamp + $remindDays * self::SECONDS_PER_DAY) < $now;
    }

    /**
     * Check if a not yet activated user account should be deleted now.
     * If reminders are enabled, the deletion period starts after the reminder mail has been sent,
     * so an account is never deleted before the user got the reminder. If reminders are disabled,
     * the deletion period starts at the registration date.
     * Only call this for users which are still unverified - an activated account must never be
     * passed in here (the caller is responsible for selecting unverified users only).
     * @param int $createdTimestamp - the registration date of the user (unix timestamp)
     * @param int $reminderSentTimestamp - the stored reminder date (unix timestamp), 0 if no reminder was sent yet
     * @param int $remindDays - the configured number of days (input_remind), 0 disables reminders
     * @param int $deleteDays - the configured number of days (input_delete), 0 disables deletion
     * @param int|null $now - the current unix timestamp; defaults to time() - overridable for tests
     * @return bool
     */
    public static function isDeletionDue(
        int $createdTimestamp,
        int $reminderSentTimestamp,
        int $remindDays,
        int $deleteDays,
        ?int $now = null
    ): bool {
        $now = $now ?? time();

        if ($deleteDays <= 0) {
            return false; // deletion is disabled
        }

        if ($remindDays > 0) {
            if ($reminderSentTimestamp <= 0) {
                return false; // wait until the reminder has been sent
            }
            $startTimestamp = $reminderSentTimestamp;
        } else {
            $startTimestamp = $createdTimestamp;
        }

        return ($startTimestamp + $deleteDays * self::SECONDS_PER_DAY) < $now;
    }
}
