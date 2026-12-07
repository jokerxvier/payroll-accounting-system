<?php

declare(strict_types=1);

namespace App\Support;

use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class SpreadsheetMoneyFormatter
{
    public const DECIMAL_FORMAT = '#,##0.00';

    public static function apply(Worksheet $sheet, string $range): void
    {
        $firstCell = explode(':', $range)[0];
        $style = $sheet->getStyle($range);
        $style->getNumberFormat()->setFormatCode(self::DECIMAL_FORMAT);

        // Keep the display responsive to edits without rounding the stored amount.
        $wholeAmount = new Conditional;
        $wholeAmount->setConditionType(Conditional::CONDITION_EXPRESSION)
            ->addCondition("MOD(ABS({$firstCell}),1)=0");
        $wholeAmount->getStyle()->getNumberFormat()->setFormatCode('#,##0');
        $style->setConditionalStyles([...$style->getConditionalStyles(), $wholeAmount]);
    }
}
