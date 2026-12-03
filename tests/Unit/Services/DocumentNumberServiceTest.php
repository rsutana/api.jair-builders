<?php

use App\Enums\DocumentType;
use App\Services\DocumentNumberService;

it('numbers each document type on its own sequence per year', function () {
    $numbers = app(DocumentNumberService::class);
    $year = now()->year;

    expect($numbers->next(DocumentType::Invoice))->toBe("INV-{$year}-00001")
        ->and($numbers->next(DocumentType::Invoice))->toBe("INV-{$year}-00002")
        ->and($numbers->next(DocumentType::SaleReturn))->toBe("RET-{$year}-00001")
        ->and($numbers->peek(DocumentType::Invoice))->toBe("INV-{$year}-00003");
});

it('restarts numbering in a new year', function () {
    $numbers = app(DocumentNumberService::class);

    $this->travelTo(now()->setDate(2026, 12, 31));
    $numbers->next(DocumentType::Payment);

    $this->travelTo(now()->setDate(2027, 1, 1));
    expect($numbers->next(DocumentType::Payment))->toBe('PAY-2027-00001');
});
