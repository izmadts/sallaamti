<?php

namespace App\Support;

use App\Models\Lead;
use App\Models\MatchmakingTimelineEvent;
use App\Models\User;
use Illuminate\Validation\ValidationException;

// Owner, 25 Dec 2026: "NC client ki initial lead details edit nai kar skta.
// Agar NC number change kar dy tu fraud bhi nai pakar skain gy." The details a
// lead came in with (name, phone, email, source, gender, city, who it is for)
// are the office's record of who the client is. A Nikah Counselor may fill
// one that is still empty, but cannot change one that already has a value;
// a blank sent for a filled one is ignored, never a clear. Trusted staff can
// change them (LeadGuard::trusted). Every change, by anyone, goes into the
// client's timeline with the old and new value.
class LeadIdentityLock
{
    public const FIELDS = ['name', 'phone', 'email', 'source', 'gender', 'city', 'looking_for'];

    private const LABELS = ['name' => 'name', 'phone' => 'phone number', 'email' => 'email', 'source' => 'lead source', 'gender' => 'gender', 'city' => 'city', 'looking_for' => 'who it is for'];

    // Same "trusted" rule as LeadGuard: admin, or leads.manage on a lead
    // that is not their own.
    public static function locksFor(?Lead $lead = null, ?User $user = null): bool
    {
        return !LeadGuard::trusted($lead, $user);
    }

    // Takes the validated input, refuses a change to a filled locked field
    // (for a plain counselor), and drops locked fields that did not change.
    // Returns the input to save plus the changes to log after saving.
    public static function apply(Lead $lead, array $validated, ?User $user = null): array
    {
        $changes = [];
        $errors = [];
        $locks = self::locksFor($lead, $user);

        foreach (self::FIELDS as $field) {
            if (!array_key_exists($field, $validated)) {
                continue;
            }

            $old = $lead->getOriginal($field);
            $new = $validated[$field];

            if (self::same($field, $old, $new)) {
                unset($validated[$field]);
                continue;
            }

            if ($locks && filled($old) && blank($new)) {
                unset($validated[$field]);
                continue;
            }

            if ($locks && filled($old)) {
                $errors[$field] = __('db.Only the office can change the client\'s :field. If it is wrong, ask the admin to correct it.', ['field' => __('db.' . self::LABELS[$field])]);
                continue;
            }

            $changes[$field] = [$old, $new];
        }

        // Notes (owner, 25 Dec 2026: "add kar skta hy"): the office's notes
        // (e.g. the Meta lead form answers) stay; a counselor can only add
        // after them, not remove or rewrite what is there.
        if ($locks && array_key_exists('notes', $validated)) {
            $old = self::squash($lead->getOriginal('notes'));
            $new = self::squash($validated['notes']);
            if ($old !== '' && $new === $old) {
                unset($validated['notes']);
            } elseif ($old !== '' && !str_starts_with($new, $old)) {
                $errors['notes'] = __('db.You can add to the notes, but not remove or change what is already written. Write your note after it.');
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [$validated, $changes];
    }

    public static function log(Lead $lead, array $changes): void
    {
        foreach ($changes as $field => [$old, $new]) {
            $label = ucfirst(self::LABELS[$field]);
            $text = filled($old)
                ? "{$label} changed from \"{$old}\" to \"{$new}\"."
                : "{$label} added: \"{$new}\".";
            MatchmakingTimelineEvent::log($lead, $lead->nikahProfile, 'details_changed', $text, ['field' => $field, 'old' => $old, 'new' => $new]);
        }
    }

    private static function squash(mixed $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', (string) $text));
    }

    private static function same(string $field, mixed $old, mixed $new): bool
    {
        $old = trim((string) $old);
        $new = trim((string) $new);

        if ($field === 'phone' && $old !== '' && $new !== '') {
            return array_intersect(LoginLookup::phoneVariants($old), LoginLookup::phoneVariants($new)) !== [];
        }
        if ($field === 'email' || $field === 'name') {
            return mb_strtolower(preg_replace('/\s+/u', ' ', $old)) === mb_strtolower(preg_replace('/\s+/u', ' ', $new));
        }

        return $old === $new;
    }
}
