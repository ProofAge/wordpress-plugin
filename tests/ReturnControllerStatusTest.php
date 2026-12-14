<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ProofAge\WordPress\Http\ReturnController;

final class ReturnControllerStatusTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function statuses(): array
    {
        return [
            'approved' => ['approved', 'approved'],
            'declined' => ['declined', 'declined'],
            'abandoned' => ['abandoned', 'abandoned'],
            'expired' => ['expired', 'expired'],
            'review' => ['review', 'pending'],
            'resubmission' => ['resubmission_requested', 'pending'],
            'documents_required' => ['documents_required', 'pending'],
            'unknown' => ['some_future_status', 'pending'],
        ];
    }

    #[DataProvider('statuses')]
    public function testBrowserStatus(string $status, string $expected): void
    {
        // The constructor needs WordPress-backed services the method does not use.
        $controller = (new ReflectionClass(ReturnController::class))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod(ReturnController::class, 'normalizeBrowserStatus');

        $this->assertSame($expected, $method->invoke($controller, $status));
    }
}
