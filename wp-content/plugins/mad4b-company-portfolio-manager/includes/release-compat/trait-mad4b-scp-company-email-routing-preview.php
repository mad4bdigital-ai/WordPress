<?php
/** Shared company email identity and read-only routing preview. No registration or writes. */
defined('ABSPATH') || exit;
trait MAD4B_SCP_Company_Email_Routing_Preview {
    public static function identity(): array {
        self::ensure_company_source();
        $config = MAD4B_SCP_Company_Communication::config();
        $profile = MAD4B_SCP_Site_Profile::profile();
        $uuid = (string)($profile['site_uuid'] ?? '');
        $environment = wp_get_environment_type();
        $email = strtolower(sanitize_email((string)($config['transactional_from_email'] ?? '')));
        // Company hostname proof is positive only on the exact boolean
        // true contract. WP_Error/unknown must never be usable for mail.
        $site_match=MAD4B_SCP_Site_Profile::site_urls_match_enrollment();
        $valid = $uuid !== '' && true === $site_match
            && $email !== '' && is_email($email);
        $source = ['site_uuid' => $uuid, 'environment' => $environment,
            'from_email' => $email, 'reply_to' => (string)($config['traveler_reply_to'] ?? ''),
            'bookings_inbox' => (string)($config['bookings_inbox'] ?? '')];
        $digest = hash('sha256', wp_json_encode($source, JSON_UNESCAPED_SLASHES));
        $receipt = get_option(self::VERIFY_OPTION, []);
        $verified = $valid && is_array($receipt)
            && ($receipt['contract'] ?? '') === 'mad4b.company-email-verification.v1'
            && ($receipt['site_uuid'] ?? '') === $uuid
            && ($receipt['identity_sha256'] ?? '') === $digest
            && ($receipt['status'] ?? '') === 'VERIFIED'
            && !empty($receipt['evidence_digest'])
            && !empty($receipt['verified_at'])
            && !empty($receipt['verifier_user_id']);
        return ['contract' => 'mad4b.company-email-identity.v1',
            'site_uuid' => $uuid, 'environment' => $environment,
            'source' => 'company-communication-operations',
            'company_display_name' => (string)($config['company_display_name'] ?? ''),
            'email_domain' => self::domain($email),
            'identity_sha256' => $digest,
            'valid' => (bool)$valid,
            'status' => $verified ? 'VERIFIED' : ($valid ? 'PENDING_VERIFICATION' : 'INCOMPLETE'),
            'verified' => (bool)$verified,
            'smtp_verified' => true === MAD4B_SCP_Company_Communication::smtpConfigured()];
    }
    private static function allowed_event(string $event): bool {
        return in_array($event, ['new_request','booking_confirmed','sales_quote',
            'traveler_support','operations_internal','operations_external'], true);
    }
    public static function resolve(string $consumer, string $event, array $context = []): array {
        self::ensure_company_source();
        $id = self::identity();
        $reasons = [];
        if (!in_array($consumer, ['fluent_forms','woocommerce','fluent_boards','company_system'], true))
            $reasons[] = 'consumer_unregistered';
        if (!self::allowed_event($event)) $reasons[] = 'event_unregistered';
        if (!$id['verified']) $reasons[] = 'company_identity_not_verified';
        if ($event === 'operations_external') $reasons[] = 'external_order_assignment_required';
        $recipients = (!$reasons && class_exists('MAD4B_SCP_Company_Communication'))
            ? MAD4B_SCP_Company_Communication::recipients($event) : [];
        if (!$recipients && !$reasons) $reasons[] = 'no_eligible_recipients';
        $configured = MAD4B_SCP_Company_Communication::config();
        $wouldSend = !$reasons && true === $id['smtp_verified']
            && ($configured['outbound_email_policy'] ?? null) === 'enabled'
            && true === MAD4B_SCP_Company_Communication::canSend();
        return ['contract' => self::CONTRACT, 'consumer' => $consumer,
            'event' => $event, 'site_uuid' => $id['site_uuid'],
            'identity_sha256' => $id['identity_sha256'],
            'status' => $reasons ? 'BLOCKED' : 'PREVIEW',
            'reasons' => array_values(array_unique($reasons)),
            'recipients' => $recipients, // internal use only; REST strips this key.
            'recipient_count' => count($recipients),
            'recipient_domains' => array_values(array_unique(array_map(
                static fn($x) => self::domain($x), $recipients))),
            'would_send' => (bool)$wouldSend, 'messages_sent' => 0, 'dry_run' => true];
    }
}
