<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Unit;

// Loaded directly instead of relying on Composer's classmap autoloading - same as the other
// helper tests in this directory.
require_once __DIR__ . '/../../helpers/AccountCleanupHelper.php';

use FrontendLoginRegister\AccountCleanupHelper;
use PHPUnit\Framework\TestCase;

/*
 * Unit tests for FrontendLoginRegister\AccountCleanupHelper - the decision logic behind the two
 * LazyCron jobs FrontendLoginRegister::remindAccount() and FrontendLoginRegister::deleteAccount().
 * These need no ProcessWire bootstrap at all - AccountCleanupHelper is pure PHP.
 */
final class AccountCleanupHelperTest extends TestCase
{
    private const DAY = 86400;

    private int $now;

    protected function setUp(): void
    {
        parent::setUp();
        $this->now = strtotime('2026-01-15 12:00:00');
    }

    /*
    |--------------------------------------------------------------------------
    | isReminderDue()
    |--------------------------------------------------------------------------
    */

    public function testReminderIsNotDueWhenRemindersAreDisabled(): void
    {
        $created = $this->now - 30 * self::DAY;

        $this->assertFalse(AccountCleanupHelper::isReminderDue($created, 0, 0, $this->now));
    }

    public function testReminderIsNotDueBeforeTheConfiguredPeriodHasPassed(): void
    {
        $created = $this->now - self::DAY + 60; // 1 minute short of one day

        $this->assertFalse(AccountCleanupHelper::isReminderDue($created, 0, 1, $this->now));
    }

    public function testReminderIsDueAfterTheConfiguredPeriodHasPassed(): void
    {
        $created = $this->now - self::DAY - 60;

        $this->assertTrue(AccountCleanupHelper::isReminderDue($created, 0, 1, $this->now));
    }

    /**
     * Regression test: the reminder timestamp used to be stored only if the automatic deletion
     * was enabled, so with deletion disabled the reminder was sent again every hour. Once a
     * reminder timestamp exists, no further reminder may be due - whatever the deletion setting.
     */
    public function testReminderIsSentOnlyOnceAsSoonAsATimestampIsStored(): void
    {
        $created = $this->now - 10 * self::DAY;
        $reminderSent = $this->now - 5 * self::DAY;

        $this->assertFalse(AccountCleanupHelper::isReminderDue($created, $reminderSent, 1, $this->now));
    }

    /*
    |--------------------------------------------------------------------------
    | isDeletionDue()
    |--------------------------------------------------------------------------
    */

    public function testDeletionIsNotDueWhenDeletionIsDisabled(): void
    {
        $created = $this->now - 365 * self::DAY;

        $this->assertFalse(AccountCleanupHelper::isDeletionDue($created, $created + self::DAY, 1, 0, $this->now));
        $this->assertFalse(AccountCleanupHelper::isDeletionDue($created, 0, 0, 0, $this->now));
    }

    public function testWithoutSentReminderTheDeletionPeriodStartsWhenTheReminderWasDue(): void
    {
        // reminder due after 1 day, deletion 3 days later: due after 4 days in total
        $this->assertFalse(AccountCleanupHelper::isDeletionDue($this->now - 3 * self::DAY, 0, 1, 3, $this->now));
        $this->assertTrue(AccountCleanupHelper::isDeletionDue($this->now - 5 * self::DAY, 0, 1, 3, $this->now));
    }

    public function testAnAccountWhoseReminderFailsIsDeletedSometime(): void
    {
        // before, an account without sent reminder was never deleted
        $created = $this->now - 365 * self::DAY;

        $this->assertTrue(AccountCleanupHelper::isDeletionDue($created, 0, 1, 3, $this->now));
    }

    public function testWithoutSentReminderNoAccountIsDeletedBeforeTheReminderWasDue(): void
    {
        // reminder due after 7 days, deletion 1 day later
        $this->assertFalse(AccountCleanupHelper::isDeletionDue($this->now - 6 * self::DAY, 0, 7, 1, $this->now));
    }

    public function testWithRemindersEnabledTheDeletionPeriodStartsAtTheReminderDate(): void
    {
        $created = $this->now - 10 * self::DAY;

        $reminderSentRecently = $this->now - 2 * self::DAY;
        $this->assertFalse(AccountCleanupHelper::isDeletionDue($created, $reminderSentRecently, 1, 3, $this->now));

        $reminderSentLongAgo = $this->now - 4 * self::DAY;
        $this->assertTrue(AccountCleanupHelper::isDeletionDue($created, $reminderSentLongAgo, 1, 3, $this->now));
    }

    public function testWithRemindersDisabledTheDeletionPeriodStartsAtTheRegistrationDate(): void
    {
        $this->assertFalse(AccountCleanupHelper::isDeletionDue($this->now - 2 * self::DAY, 0, 0, 3, $this->now));
        $this->assertTrue(AccountCleanupHelper::isDeletionDue($this->now - 4 * self::DAY, 0, 0, 3, $this->now));
    }

    public function testDefaultsToTheCurrentTimeWhenNoTimestampIsGiven(): void
    {
        $this->assertTrue(AccountCleanupHelper::isReminderDue(time() - 2 * self::DAY, 0, 1));
        $this->assertTrue(AccountCleanupHelper::isDeletionDue(time() - 4 * self::DAY, 0, 0, 3));
    }

    /*
    |--------------------------------------------------------------------------
    | deletionTimestamp() - the deletion date shown in the reminder mail
    |--------------------------------------------------------------------------
    */

    public function testDeletionTimestampIsNullIfDeletionIsDisabled(): void
    {
        $this->assertNull(AccountCleanupHelper::deletionTimestamp($this->now, 0, 1, 0));
    }

    public function testDeletionTimestampStartsAtTheSentReminder(): void
    {
        $created = $this->now - 10 * self::DAY;
        $reminderSent = $this->now - 2 * self::DAY;

        $this->assertSame(
            $reminderSent + 3 * self::DAY,
            AccountCleanupHelper::deletionTimestamp($created, $reminderSent, 1, 3)
        );
    }

    public function testDeletionTimestampStartsAtTheDueReminderDateIfNoReminderWasSent(): void
    {
        $created = $this->now - 10 * self::DAY;

        $this->assertSame(
            $created + (7 + 3) * self::DAY,
            AccountCleanupHelper::deletionTimestamp($created, 0, 7, 3)
        );
    }

    public function testDeletionTimestampStartsAtTheRegistrationIfRemindersAreDisabled(): void
    {
        $created = $this->now - 10 * self::DAY;

        $this->assertSame($created + 3 * self::DAY, AccountCleanupHelper::deletionTimestamp($created, 0, 0, 3));
    }

    public function testDeletionIsDueExactlyAfterTheDeletionTimestamp(): void
    {
        // the date in the reminder mail must match the real deletion
        $created = $this->now - 10 * self::DAY;
        $reminderSent = $this->now - 5 * self::DAY;
        $deletion = AccountCleanupHelper::deletionTimestamp($created, $reminderSent, 1, 3);

        $this->assertFalse(AccountCleanupHelper::isDeletionDue($created, $reminderSent, 1, 3, $deletion));
        $this->assertTrue(AccountCleanupHelper::isDeletionDue($created, $reminderSent, 1, 3, $deletion + 1));
    }
}
