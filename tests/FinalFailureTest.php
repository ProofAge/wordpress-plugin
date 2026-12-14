<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ProofAge\WordPress\Verification\FinalFailure;

final class FinalFailureTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function finalStatuses(): array
    {
        return ['declined' => ['declined'], 'abandoned' => ['abandoned'], 'expired' => ['expired'], 'failed' => ['failed']];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function pendingStatuses(): array
    {
        return [
            'created' => ['created'],
            'started' => ['started'],
            'submitted' => ['submitted'],
            'resubmission_requested' => ['resubmission_requested'],
            'review' => ['review'],
            'documents_required' => ['documents_required'],
            'unknown' => ['some_future_status'],
        ];
    }

    #[DataProvider('finalStatuses')]
    public function testFinalStatusesEndTheVerification(string $status): void
    {
        $this->assertTrue(FinalFailure::isFinal($status));
    }

    #[DataProvider('pendingStatuses')]
    public function testEveryOtherStatusIsStillPending(string $status): void
    {
        $this->assertFalse(FinalFailure::isFinal($status));
    }
}
