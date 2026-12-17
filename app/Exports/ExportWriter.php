<?php

declare(strict_types=1);

namespace App\Exports;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use RuntimeException;

/**
 * Writes one export as CSV, with a UTF-8 byte order mark so Excel shows Arabic correctly, or as an Excel workbook (§9).
 *
 * A text cell that starts with a character spreadsheets read as a formula is prefixed with an apostrophe, so a message can never
 * run as a formula when the file is opened.
 */
final class ExportWriter
{
    /** @var resource|null */
    private $handle = null;

    private ?XlsxWriter $xlsx = null;

    public function __construct(
        private readonly string $path,
        private readonly string $format,
    ) {}

    public function open(): void
    {
        if ($this->format === 'xlsx') {
            $this->xlsx = new XlsxWriter;
            $this->xlsx->openToFile($this->path);

            return;
        }

        $handle = fopen($this->path, 'wb');

        if ($handle === false) {
            throw new RuntimeException('The export file could not be created.');
        }

        fwrite($handle, "\xEF\xBB\xBF");
        $this->handle = $handle;
    }

    /**
     * @param  list<mixed>  $values
     */
    public function write(array $values): void
    {
        $cells = array_map(fn (mixed $value): string => $this->cell($value), $values);

        if ($this->xlsx !== null) {
            $this->xlsx->addRow(Row::fromValues($cells));

            return;
        }

        if (is_resource($this->handle)) {
            fputcsv($this->handle, $cells);
        }
    }

    public function close(): void
    {
        if ($this->xlsx !== null) {
            $this->xlsx->close();
        }

        if (is_resource($this->handle)) {
            fclose($this->handle);
        }

        $this->handle = null;
        $this->xlsx = null;
    }

    private function cell(mixed $value): string
    {
        // A number is never a formula. Group ids are negative, and they must stay as Telegram wrote them.
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        $text = is_scalar($value) ? (string) $value : '';

        return $text !== '' && str_contains("=+-@\t\r", $text[0]) ? "'".$text : $text;
    }
}
