<?php

use App\Support\DomainEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

final class SampleDomainEvent extends DomainEvent {}

it('populates metadata and implements ShouldDispatchAfterCommit', function (): void {
    $event = new SampleDomainEvent(
        branch_id: 1,
        user_id: 7,
        source_type: 'sales_invoice',
        source_id: 42,
    );

    expect($event)->toBeInstanceOf(ShouldDispatchAfterCommit::class)
        ->and($event->id)->not->toBeEmpty()
        ->and($event->occurred_at->timezoneName)->toBe('Africa/Addis_Ababa')
        ->and($event->branch_id)->toBe(1)
        ->and($event->user_id)->toBe(7)
        ->and($event->source_type)->toBe('sales_invoice')
        ->and($event->source_id)->toBe(42)
        ->and($event->toArray())->toMatchArray([
            'branch_id' => 1,
            'user_id' => 7,
            'source_type' => 'sales_invoice',
            'source_id' => 42,
        ]);
});

it('dispatches domain events only after a database transaction commits', function (): void {
    $received = [];

    Event::listen(SampleDomainEvent::class, function (SampleDomainEvent $event) use (&$received): void {
        $received[] = $event->source_id;
    });

    DB::transaction(function () use (&$received): void {
        SampleDomainEvent::dispatch(1, 7, 'sales_invoice', 101);
        expect($received)->toBe([]);
    });

    expect($received)->toBe([101]);
});

it('does not dispatch domain events when a database transaction rolls back', function (): void {
    $received = [];

    Event::listen(SampleDomainEvent::class, function (SampleDomainEvent $event) use (&$received): void {
        $received[] = $event->source_id;
    });

    try {
        DB::transaction(function (): void {
            SampleDomainEvent::dispatch(1, 7, 'sales_invoice', 202);
            throw new RuntimeException('Simulated rollback');
        });
    } catch (RuntimeException) {
        // Expected rollback.
    }

    expect($received)->toBe([]);
});
