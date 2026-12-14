/**
 * When to poll the verification status next. Kept free of the DOM so a node test can load it.
 * The numbers match the ProofAge Shopify age gate.
 */
const proofAgePollSchedule = (() => {
    // Poll every 2 s while the status is moving, so a visitor sees the result quickly.
    const fastIntervalMs = 2000;
    // After 2 minutes without a status change, slow to 10 s: an idle tab must not use up the API rate limit.
    const slowAfterMs = 2 * 60 * 1000;
    const slowIntervalMs = 10000;
    // Give up after 30 minutes without any status change and leave the gate on its start state.
    const ceilingMs = 30 * 60 * 1000;

    // state: { statusKey, changedAt } or null on the first answer. Any change of status restarts the clock.
    const next = (state, statusKey, now) => {
        const current = state && state.statusKey === statusKey ? state : { statusKey, changedAt: now };
        const elapsed = now - current.changedAt;

        if (elapsed >= ceilingMs) {
            return { state: current, stop: true, delayMs: 0 };
        }

        return {
            state: current,
            stop: false,
            delayMs: elapsed >= slowAfterMs ? slowIntervalMs : fastIntervalMs,
        };
    };

    return { next, fastIntervalMs, slowAfterMs, slowIntervalMs, ceilingMs };
})();

if (typeof module !== 'undefined' && module.exports) {
    module.exports = { proofAgePollSchedule };
}

(() => {
    if (typeof window === 'undefined') {
        return;
    }

    const config = window.ProofAgeWordPress;
    const pendingUrlKey = 'proofage-pending-url';
    const pendingVerificationKey = 'proofage-verification-id';

    if (!config) {
        return;
    }

    const getVerificationLanguage = () => {
        const documentLanguage = document.documentElement?.lang || '';

        return documentLanguage || config.language || '';
    };

    let verificationModal = null;
    let verificationPollIntervalId = null;
    // Bumped by every stop, so a tick that is awaiting a response when its chain is stopped cannot
    // schedule another one or act on the modal of a newer chain.
    let verificationPollGeneration = 0;
    let verificationModalCloseTimeoutId = null;

    const getVerificationModal = () => {
        if (verificationModal) {
            return verificationModal;
        }

        const root = document.createElement('div');
        root.className = 'proofage-verification-modal';
        root.hidden = true;

        const dialog = document.createElement('div');
        dialog.className = 'proofage-verification-modal__dialog';
        dialog.setAttribute('role', 'dialog');
        dialog.setAttribute('aria-modal', 'true');
        dialog.setAttribute('aria-labelledby', 'proofage-verification-modal-title');

        const closeButton = document.createElement('button');
        closeButton.type = 'button';
        closeButton.className = 'proofage-verification-modal__close';
        closeButton.setAttribute('aria-label', config.messages.iframeClose || 'Close');
        closeButton.textContent = '\u00d7';
        closeButton.addEventListener('click', () => {
            dismissVerificationModal();
        });

        const iframe = document.createElement('iframe');
        iframe.className = 'proofage-verification-modal__frame';
        iframe.title = config.messages.iframeTitle || 'Verification';
        // Same as the ProofAge Browser SDK's iframe: digital-credentials-get lets the digital ID wallet
        // step open the browser's wallet prompt, and the motion sensors let "Mobile devices only"
        // tell a phone from an Android emulator on a computer.
        iframe.setAttribute('allow', 'camera *; microphone *; fullscreen *; digital-credentials-get *; accelerometer *; gyroscope *');
        iframe.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
        dialog.append(closeButton);
        dialog.append(iframe);
        root.append(dialog);

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !root.hidden) {
                dismissVerificationModal();
            }
        });

        document.body.append(root);

        verificationModal = {
            root,
            iframe,
            origin: '',
        };

        return verificationModal;
    };

    const openVerificationModal = (url) => {
        const modal = getVerificationModal();
        stopVerificationModalAutoClose();
        modal.origin = new URL(url, window.location.href).origin;
        modal.iframe.src = url;
        modal.root.hidden = false;
        document.body.classList.add('proofage-verification-modal-open');
    };

    const closeVerificationModal = ({ stopPolling = true } = {}) => {
        if (!verificationModal) {
            return;
        }

        stopVerificationModalAutoClose();

        if (stopPolling) {
            stopVerificationPolling();
        }

        verificationModal.root.hidden = true;
        verificationModal.iframe.src = 'about:blank';
        verificationModal.origin = '';
        document.body.classList.remove('proofage-verification-modal-open');
    };

    const clearPendingVerificationState = ({ clearPendingUrl = false } = {}) => {
        localStorage.removeItem(pendingVerificationKey);

        if (clearPendingUrl) {
            localStorage.removeItem(pendingUrlKey);
        }
    };

    const dismissVerificationModal = () => {
        clearPendingVerificationState({ clearPendingUrl: true });
        closeVerificationModal();
    };

    const stopVerificationPolling = () => {
        verificationPollGeneration += 1;

        if (verificationPollIntervalId === null) {
            return;
        }

        window.clearTimeout(verificationPollIntervalId);
        verificationPollIntervalId = null;
    };

    const stopVerificationModalAutoClose = () => {
        if (verificationModalCloseTimeoutId === null) {
            return;
        }

        window.clearTimeout(verificationModalCloseTimeoutId);
        verificationModalCloseTimeoutId = null;
    };

    const scheduleVerificationModalClose = () => {
        if (!verificationModal || verificationModal.root.hidden) {
            return;
        }

        stopVerificationModalAutoClose();
        verificationModalCloseTimeoutId = window.setTimeout(() => {
            closeVerificationModal({ stopPolling: false });
        }, 3000);
    };

    const startVerification = async (returnUrl) => {
        const response = await fetch(config.sessionEndpoint, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': config.nonce,
            },
            body: JSON.stringify({
                return_url: returnUrl || window.location.href,
                language: getVerificationLanguage(),
            }),
        });

        if (!response.ok) {
            let message = config.messages.error || 'Unable to start verification.';

            try {
                const payload = await response.json();

                if (typeof payload?.message === 'string' && payload.message !== '') {
                    message = payload.message;
                }
            } catch (_error) {
                // Fall back to the configured storefront copy when the error payload is unavailable.
            }

            throw new Error(message);
        }

        return response.json();
    };

    const terminalFailureStatuses = new Set([
        'declined',
        'abandoned',
        'expired',
        'failed',
    ]);

    const stripProofAgeStatus = (inputUrl) => {
        const url = new URL(inputUrl || window.location.href, window.location.origin);
        url.searchParams.delete('proofage_status');

        return url.toString();
    };

    const pollVerificationStatus = (verificationId, returnUrl) => {
        if (!verificationId) {
            return;
        }

        stopVerificationPolling();

        const generation = verificationPollGeneration;
        const maxConsecutiveFailures = 30;
        let consecutiveFailures = 0;
        let pollState = null;

        const isCurrent = () => generation === verificationPollGeneration;

        const scheduleNext = (delayMs) => {
            if (!isCurrent()) {
                return;
            }

            verificationPollIntervalId = window.setTimeout(tick, delayMs);
        };

        const handleFailure = () => {
            consecutiveFailures += 1;

            if (consecutiveFailures >= maxConsecutiveFailures) {
                stopVerificationPolling();
                return;
            }

            scheduleNext(proofAgePollSchedule.fastIntervalMs);
        };

        const tick = async () => {
            try {
                const response = await fetch(config.statusEndpoint, {
                    headers: {
                        'X-WP-Nonce': config.nonce,
                    },
                });

                if (!isCurrent()) {
                    return;
                }

                if (!response.ok) {
                    handleFailure();
                    return;
                }

                const payload = await response.json();

                if (!isCurrent()) {
                    return;
                }

                consecutiveFailures = 0;

                if (!payload.verified && !payload.state?.verification_id) {
                    // The session is gone (its cookie expired): there is nothing left to wait for.
                    stopVerificationPolling();
                    clearPendingVerificationState();
                    return;
                }

                if (payload.verified) {
                    stopVerificationPolling();
                    closeVerificationModal();
                    resumePendingAction(returnUrl);
                    return;
                }

                if (terminalFailureStatuses.has(payload.state?.status)) {
                    stopVerificationPolling();
                    clearPendingVerificationState();
                    closeVerificationModal();

                    const failureUrl = new URL(stripProofAgeStatus(returnUrl || window.location.href), window.location.origin);
                    failureUrl.searchParams.set('proofage_status', payload.state.status);
                    window.location.assign(failureUrl.toString());
                    return;
                }

                // The live ProofAge status follows the person's progress; the stored state only moves on webhooks.
                const statusKey = payload.provider_status || payload.state?.status || 'pending';
                const step = proofAgePollSchedule.next(pollState, statusKey, Date.now());
                pollState = step.state;

                if (step.stop) {
                    // Nothing changed for too long: stop and close the modal, but keep the pending
                    // verification id, so a later page load resumes polling and a late approval is not lost.
                    stopVerificationPolling();
                    closeVerificationModal();
                    return;
                }

                scheduleNext(step.delayMs);
            } catch (_error) {
                if (isCurrent()) {
                    handleFailure();
                }
            }
        };

        scheduleNext(proofAgePollSchedule.fastIntervalMs);
    };

    const launchHostedFlow = (payload) => {
        if (payload.launch_mode === 'iframe') {
            openVerificationModal(payload.url);
            pollVerificationStatus(payload.verification_id, payload.state?.return_url || window.location.href);
            return;
        }

        if (payload.launch_mode === 'new_tab') {
            const popup = window.open(payload.url, '_blank');

            if (!popup) {
                window.location.assign(payload.url);
                return;
            }

            pollVerificationStatus(payload.verification_id, payload.state?.return_url || window.location.href);
            return;
        }

        window.location.assign(payload.url);
    };

    const handleStartClick = async (event) => {
        const trigger = event.target.closest('[data-proofage-start]');

        if (!trigger) {
            return;
        }

        event.preventDefault();

        try {
            const returnUrl = trigger.dataset.proofageReturnUrl || window.location.href;
            const payload = await startVerification(returnUrl);
            localStorage.setItem(pendingVerificationKey, payload.verification_id);
            launchHostedFlow(payload);
        } catch (error) {
            window.alert(error.message);
        }
    };

    const handleProtectedAddToCart = async (event) => {
        const link = event.target.closest('[data-proofage-protected-add-to-cart]');

        if (!link) {
            return;
        }

        event.preventDefault();
        localStorage.setItem(pendingUrlKey, link.href);

        try {
            const payload = await startVerification(window.location.href);
            localStorage.setItem(pendingVerificationKey, payload.verification_id);
            launchHostedFlow(payload);
        } catch (error) {
            window.alert(error.message);
        }
    };

    const resumePendingAction = (redirectUrl) => {
        const pendingUrl = localStorage.getItem(pendingUrlKey);
        const nextUrl = stripProofAgeStatus(redirectUrl || window.location.href);

        if (pendingUrl) {
            localStorage.removeItem(pendingUrlKey);
            clearPendingVerificationState();
            window.location.assign(pendingUrl);
            return;
        }

        clearPendingVerificationState();

        if (nextUrl !== stripProofAgeStatus(window.location.href)) {
            window.location.assign(nextUrl);
            return;
        }

        if (nextUrl === window.location.href) {
            window.location.reload();
            return;
        }

        window.location.replace(nextUrl);
    };

    window.addEventListener('message', (event) => {
        if (
            verificationModal
            && verificationModal.origin !== ''
            && event.origin === verificationModal.origin
            && event.data?.type === 'KYC_COMPLETE'
        ) {
            scheduleVerificationModalClose();
            return;
        }

        if (event.origin !== window.location.origin) {
            return;
        }

        if (event.data?.source !== 'proofage-wordpress') {
            return;
        }

        if (event.data.status === 'approved') {
            closeVerificationModal();
            resumePendingAction(event.data.redirectUrl);
            return;
        }

        if (terminalFailureStatuses.has(event.data.status) && event.data.redirectUrl) {
            closeVerificationModal();
            window.location.assign(event.data.redirectUrl);
            return;
        }

        if (event.data.redirectUrl) {
            closeVerificationModal();
            window.location.assign(event.data.redirectUrl);
        }
    });

    document.addEventListener('click', handleStartClick);
    document.addEventListener('click', handleProtectedAddToCart);

    const proofageStatus = new URLSearchParams(window.location.search).get('proofage_status');

    if (proofageStatus === 'approved') {
        resumePendingAction(window.location.href);
    } else {
        const pendingVerificationId = localStorage.getItem(pendingVerificationKey);

        if (pendingVerificationId && (proofageStatus === 'pending' || proofageStatus === 'review' || !proofageStatus)) {
            pollVerificationStatus(pendingVerificationId, window.location.href);
        }
    }
})();
