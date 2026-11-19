<?php

declare(strict_types=1);

use App\Services\Database\OperationalCopyCatalog;
use Illuminate\Validation\ValidationException;

uses(Tests\TestCase::class);

function copyCatalog(): OperationalCopyCatalog
{
    return new OperationalCopyCatalog([
        'lines' => ['label' => 'Lines', 'requires' => ['documents', 'materials']],
        'documents' => ['label' => 'Documents', 'requires' => []],
        'materials' => ['label' => 'Materials', 'requires' => ['units']],
        'units' => ['label' => 'Units', 'requires' => []],
    ]);
}

it('expands transitive dependencies once and places prerequisites before dependents', function () {
    expect(copyCatalog()->resolve('include', ['lines', 'materials', 'lines']))
        ->toBe(['documents', 'units', 'materials', 'lines']);
});

it('rejects exclusions that would leave dependent data without its prerequisites', function () {
    expect(fn () => copyCatalog()->resolve('exclude', ['units']))->toThrow(ValidationException::class);
    expect(copyCatalog()->resolve('exclude', ['units', 'materials', 'lines']))->toBe(['documents'])
        ->and(copyCatalog()->resolve('exclude', copyCatalog()->tables()))->toBe([])
        ->and(copyCatalog()->resolve('empty', []))->toBe([]);
});

it('rejects unknown tables and empty include selections', function (array $tables) {
    expect(fn () => copyCatalog()->resolve('include', $tables))->toThrow(ValidationException::class);
})->with([[[]], [['users']], [[['invalid']]]]);

it('copies a complete aggregate without introducing a circular insert order', function () {
    $catalog = new OperationalCopyCatalog([
        'documents' => ['label' => 'Documents', 'requires' => [], 'with' => ['lines']],
        'lines' => ['label' => 'Lines', 'requires' => ['documents']],
    ]);
    expect($catalog->resolve('include', ['documents']))->toBe(['documents', 'lines'])
        ->and($catalog->resolve('include', ['lines']))->toBe(['documents', 'lines']);
    expect(fn () => $catalog->resolve('exclude', ['lines']))->toThrow(ValidationException::class);
});

it('rejects missing dependency declarations and cycles before copying', function (array $definitions) {
    expect(fn () => new OperationalCopyCatalog($definitions))->toThrow(LogicException::class);
})->with([
    [['materials' => ['label' => 'Materials', 'requires' => ['missing']]]],
    [['a' => ['label' => 'A', 'requires' => ['b']], 'b' => ['label' => 'B', 'requires' => ['a']]]],
    [['a' => ['label' => 'A', 'requires' => ['a']]]],
]);

it('keeps partner aggregates complete in database copies', function () {
    $tables = app(OperationalCopyCatalog::class)->resolve('include', ['partners']);
    expect($tables)->toContain('partners', 'partner_details', 'partner_partner_type', 'partner_types');
    expect(array_search('partners', $tables, true))->toBeLessThan(array_search('partner_details', $tables, true));
});
