<?php

use App\Services\WritingCheck;

// O verificador da anotação roda na tela (resources/js/lib/writing-check.ts) e no servidor
// (WritingCheck). As frases de tests/fixtures/writing-check.json levam o resultado da tela,
// gerado por scripts/writing-check-fixture.mjs; o servidor tem de dar o mesmo.

test('o verificador do servidor dá o mesmo resultado que o da tela', function () {
    $cases = json_decode(file_get_contents(__DIR__.'/../fixtures/writing-check.json'), true);

    expect($cases)->not->toBeEmpty();

    foreach ($cases as $case) {
        expect(WritingCheck::check($case['text']))->toBe(['ok' => $case['ok'], 'message' => $case['message']], $case['text']);
    }
});
