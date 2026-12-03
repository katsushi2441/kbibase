<?php

namespace App\Support;

/**
 * 表のセルの見せ方。数は桁区切りで右寄せにするが、番号の列（商品ID・受注番号・JAN・型番・年 など）は
 * 数として読まない（商品ID 309088 が「309,088」と出ていた・2026-12-04）。
 */
class Cell
{
    /** 列の名前が、数えた量ではなく番号・符号を表すか */
    public static function isCode(string $col): bool
    {
        return (bool) preg_match('/(ID|(^|_)id$|番号|No\.?$|コード|JAN|GTIN|型番|品番|郵便|電話|^年度?$)/u', $col);
    }

    /** 桁区切りで右寄せにする値か */
    public static function isNumber(string $col, mixed $v): bool
    {
        return is_numeric($v) && ! self::isCode($col);
    }

    /** 見せる文字（数は桁区切り・小数は2桁、番号はそのまま） */
    public static function text(string $col, mixed $v): string
    {
        if (! self::isNumber($col, $v)) {
            return (string) $v;
        }
        $f = (float) $v;

        return number_format($f, floor($f) == $f ? 0 : 2);
    }
}
