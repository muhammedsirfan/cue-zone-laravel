<?php

declare(strict_types=1);

use App\Support\DataTable\CsvWriter;

// Export cells are built from user-controlled text — a profile name, a device
// name, a campaign title. Excel executes a cell starting `=`, `+`, `-` or `@`
// when the file is opened, so an ordinary user could otherwise plant a formula
// that runs inside an administrator's export.

it('neutralises a formula trigger', function (string $value): void {
    expect(CsvWriter::cell($value))->toStartWith("'");
})->with([
    '=HYPERLINK("https://evil.test","Open")',
    '=cmd|\'/c calc\'!A0',
    '+1+1',
    '@SUM(A1)',
    '-alice@example.com',
    // Leading whitespace does not stop a spreadsheet evaluating what follows.
    ' =HYPERLINK("https://evil.test","Open")',
    "\t=cmd|'/c calc'!A0",
    "\n=1+1",
]);

it('leaves ordinary values, including negative numbers, alone', function (string $value): void {
    expect(CsvWriter::cell($value))->toBe($value);
})->with([
    'Normal Name',
    '-5',
    '3.14',
    '',
    'a=b',
    // A dash placeholder is not a formula, and turning it into text would show
    // a stray apostrophe in every empty cell of an export.
    '-',
    '--',
]);
