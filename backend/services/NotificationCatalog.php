<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Notification type codes, the category a person can mute, and the short
 * English sentence sent to the phone's notification tray. The in-app list
 * stays a type code; the app translates it.
 *
 * No longer created (the app has no approval, comments, escalation or
 * reminders), but old rows stay readable: entry_submitted, entry_approved,
 * entry_rejected, entry_comment, reminder_day3, reminder_day5, missed_submit,
 * entry_escalated, entry_escalated_manager, month_locked.
 */
final class NotificationCatalog
{
    /** @var array<string, string> category code => English label (ERP and docs) */
    public const CATEGORIES = [
        'entries' => 'Entries',
        'announcements' => 'Announcements',
        'profile' => 'Profile',
        'account' => 'Account',
        'deadlines' => 'Reminders',
    ];

    /** @var array<string, string> type => category */
    public const TYPE_CATEGORY = [
        'entry_edited_by_admin' => 'entries',
        'entry_submitted' => 'entries',
        'entry_approved' => 'entries',
        'entry_rejected' => 'entries',
        'entry_comment' => 'entries',
        'office_edit' => 'entries',
        'announcement_published' => 'announcements',
        'profile_change_requested' => 'profile',
        'profile_change_approved' => 'profile',
        'profile_change_rejected' => 'profile',
        'password_reset_requested' => 'account',
        'password_reset_completed' => 'account',
        'login_closed' => 'account',
        'reminder_day3' => 'deadlines',
        'reminder_day5' => 'deadlines',
        'missed_submit' => 'deadlines',
        'entry_escalated' => 'deadlines',
        'entry_escalated_manager' => 'deadlines',
        'month_locked' => 'deadlines',
    ];

    /**
     * Types the ERP header bell shows for the signed-in office user.
     * Field-staff reminders stay in the phone app.
     *
     * @var list<string>
     */
    public const ERP_TYPES = [
        'entry_submitted',
        'entry_escalated',
        'entry_escalated_manager',
        'missed_submit',
        'profile_change_requested',
        'password_reset_requested',
        'month_locked',
    ];

    public static function category(string $type): string
    {
        return self::TYPE_CATEGORY[$type] ?? 'entries';
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{title: string, body: string}
     */
    public static function pushCopy(string $type, array $payload): array
    {
        $title = isset($payload['title']) && is_string($payload['title']) ? trim($payload['title']) : '';

        $body = match ($type) {
            'entry_edited_by_admin' => self::adminEditPush($payload),
            'office_edit' => 'The office updated submitted figures in Bonus Calc.',
            'announcement_published' => $title !== '' ? $title : 'A new announcement was published.',
            'profile_change_approved' => 'Your profile change was approved.',
            'profile_change_rejected' => 'Your profile change was not approved.',
            'profile_change_requested' => 'A profile change is waiting for approval.',
            'password_reset_completed' => 'The office reset your password. Sign in with the new one-time password they give you.',
            'password_reset_requested' => 'A password reset was requested.',
            'login_closed' => 'This app login has been closed.',
            default => 'You have a new notification.',
        };

        return ['title' => 'Yorilife Team', 'body' => $body];
    }

    /** @param array<string, mixed> $payload */
    private static function adminEditPush(array $payload): string
    {
        $product = isset($payload['productName']) && is_string($payload['productName']) ? trim($payload['productName']) : '';
        $month = isset($payload['monthLabel']) && is_string($payload['monthLabel']) ? trim($payload['monthLabel']) : '';
        $what = $product !== '' ? ' for ' . $product : '';
        $when = $month !== '' ? ' (' . $month . ')' : '';

        return 'Super Admin corrected the submitted figures' . $what . $when . '.';
    }

}
