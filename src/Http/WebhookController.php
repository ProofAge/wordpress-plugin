<?php

namespace ProofAge\WordPress\Http;

use ProofAge\WordPress\ProofAge\WebhookSignatureVerifier;
use ProofAge\WordPress\Support\Connection;
use ProofAge\WordPress\Verification\FinalFailure;
use ProofAge\WordPress\Verification\SessionManager;

if (! defined('ABSPATH')) {
    exit;
}
use WP_REST_Request;
use WP_REST_Response;

final class WebhookController
{
    public function __construct(
        private readonly SessionManager $sessionManager,
        private readonly WebhookSignatureVerifier $signatureVerifier,
    ) {
    }

    public function handle(WP_REST_Request $request): WP_REST_Response
    {
        $timestamp = (string) $request->get_header('x-timestamp');
        $signature = (string) $request->get_header('x-hmac-signature');
        $rawBody = $request->get_body();
        $secretKey = Connection::secretKey();

        // 410 tells ProofAge to delete the subscription: this site holds no key that can verify
        // its deliveries (the key was deleted, or the site disconnected and the subscription
        // survived). A missing or stale timestamp stays 401, so a wrong server clock never
        // deletes the subscription.
        if ($secretKey === '') {
            return $this->rejected(410);
        }

        if (! $this->signatureVerifier->isFresh($timestamp)) {
            return $this->rejected(401);
        }

        if (! $this->signatureVerifier->matches($timestamp, $rawBody, $signature, $secretKey)) {
            return $this->rejected(410);
        }

        $payload = json_decode($rawBody, true);

        if (! is_array($payload)) {
            return new WP_REST_Response([
                'ok' => false,
                'message' => 'Invalid JSON payload.',
            ], 400);
        }

        // A correction of document fields (event "data.updated") is not a decision: the status in it
        // is the current one, so acknowledge it and leave the stored session alone. The plugin keeps
        // no document fields.
        if (($payload['event'] ?? 'status.updated') === 'data.updated') {
            return new WP_REST_Response([
                'ok' => true,
            ], 200);
        }

        $verificationId = (string) ($payload['verification_id'] ?? '');
        $status = (string) ($payload['status'] ?? '');

        if ($verificationId === '' || $status === '') {
            return new WP_REST_Response([
                'ok' => false,
                'message' => 'Missing verification_id or status.',
            ], 400);
        }

        if ($status === 'approved') {
            $this->sessionManager->markApproved($verificationId, [
                'external_id' => (string) ($payload['external_id'] ?? ''),
            ]);
        } elseif (FinalFailure::isFinal($status)) {
            $this->sessionManager->markFailed($verificationId, $status);
        } else {
            $this->sessionManager->markPendingStatus($verificationId, $status);
        }

        return new WP_REST_Response([
            'ok' => true,
        ], 200);
    }

    private function rejected(int $status): WP_REST_Response
    {
        return new WP_REST_Response([
            'ok' => false,
            'message' => 'Invalid signature.',
        ], $status);
    }
}
