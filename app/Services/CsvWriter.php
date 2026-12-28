<?php

namespace App\Services;

/**
 * The one way to write CSV files. People open them in a spreadsheet, which would run a text such as
 * `=HYPERLINK(…)` typed as a customer's name: such texts get an apostrophe in front, numbers stay as they are.
 */
class CsvWriter
{
    /**
     * @var resource
     */
    private $handle;

    public function __construct()
    {
        $this->handle = fopen('php://temp', 'r+') ?: throw new \RuntimeException('Could not open a temporary file.');
    }

    /**
     * No escape character: with PHP's own backslash, a text ending in `\"` could start a cell of its own.
     *
     * @param  array<array-key, mixed>  $values
     */
    public function row(array $values): static
    {
        fputcsv($this->handle, array_map($this->cell(...), $values), escape: '');

        return $this;
    }

    public function contents(): string
    {
        rewind($this->handle);

        return (string) stream_get_contents($this->handle);
    }

    private function cell(mixed $value): string
    {
        $text = is_scalar($value) ? (string) $value : '';

        return ! is_numeric($text) && preg_match('/^\s*[=+\-@]|^[\t\r]/', $text) === 1 ? "'".$text : $text;
    }
}
