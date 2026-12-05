<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Notification type codes, the category a person can mute, and the short
 * English sentence sent to the phone's notification tray. The in-app list
 * stays a type code; the app translates it.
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
        $until = isset($payload['resubmitUntil']) && is_string($payload['resubmitUntil']) ? $payload['resubmitUntil'] : '';
        $title = isset($payload['title']) && is_string($payload['title']) ? trim($payload['title']) : '';
        $locked = !empty($payload['locked']);

        $body = match ($type) {
            'entry_approved' => 'An entry was approved.',
            'entry_rejected' => $until !== ''
                ? 'An entry was rejected. Resubmit by ' . $until . '.'
                : 'An entry was rejected.',
            'entry_comment' => self::commentPush($payload),
            'entry_submitted' => 'A new submission is waiting for approval.',
            'office_edit' => 'The office updated figures after approval.',
            'announcement_published' => $title !== '' ? $title : 'A new announcement was published.',
            'profile_change_approved' => 'Your profile change was approved.',
            'profile_change_rejected' => 'Your profile change was not approved.',
            'profile_change_requested' => 'A profile change is waiting for approval.',
            'password_reset_completed' => 'The office reset your password. Sign in with the new one-time password they give you.',
            'password_reset_requested' => 'A password reset was requested.',
            'login_closed' => 'This app login has been closed.',
            'reminder_day3' => 'Please submit your figures. This is day 3 of the window.',
            'reminder_day5' => 'Today is the last day to submit your figures.',
            'missed_submit' => 'An employee missed the submit deadline.',
            'entry_escalated', 'entry_escalated_manager' => 'An unapproved entry was escalated to Super Admin.',
            'month_locked' => $locked
                ? 'The month is now locked.'
                : 'Today is the last day before the month locks.',
            default => 'You have a new notification.',
        };

        return ['title' => 'Yorilife Team', 'body' => $body];
    }

    /** @param array<string, mixed> $payload */
    private static function commentPush(array $payload): string
    {
        $name = isset($payload['authorName']) && is_string($payload['authorName']) ? trim($payload['authorName']) : '';
        $product = isset($payload['productName']) && is_string($payload['productName']) ? trim($payload['productName']) : '';
        $snippet = isset($payload['snippet']) && is_string($payload['snippet']) ? trim($payload['snippet']) : '';
        if ($name === '' && $product === '' && $snippet === '') {
            return 'A new comment was added on an entry.';
        }
        $who = $name !== '' ? $name : 'Someone';
        $where = $product !== '' ? ' on ' . $product : '';
        $tail = $snippet !== '' ? ': ' . $snippet : '.';

        return $who . ' commented' . $where . $tail;
    }
}
