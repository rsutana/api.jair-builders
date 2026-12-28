<?php

use App\Models\Lookups\DocumentType;
use App\Services\DocumentNumberService;

it('numbers each document type on its own sequence per year', function () {
    $numbers = app(DocumentNumberService::class);
    $year = now()->year;

    expect($numbers->next(DocumentType::INVOICE, mainStore()))->toBe("INV-MAIN-{$year}-00001")
        ->and($numbers->next(DocumentType::INVOICE, mainStore()))->toBe("INV-MAIN-{$year}-00002")
        ->and($numbers->next(DocumentType::SALE_RETURN, mainStore()))->toBe("RET-MAIN-{$year}-00001")
        ->and($numbers->peek(DocumentType::INVOICE, mainStore()))->toBe("INV-MAIN-{$year}-00003");
});

it('restarts numbering in a new year', function () {
    $numbers = app(DocumentNumberService::class);

    $this->travelTo(now()->setDate(2026, 12, 31));
    $numbers->next(DocumentType::PAYMENT, mainStore());

    $this->travelTo(now()->setDate(2027, 1, 1));
    expect($numbers->next(DocumentType::PAYMENT, mainStore()))->toBe('PAY-MAIN-2027-00001');
});
