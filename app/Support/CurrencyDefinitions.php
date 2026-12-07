<?php

declare(strict_types=1);

namespace App\Support;

/**
 * ISO 4217 List One, published 2026-09-17 by SIX (retrieved 2026-11-29).
 * https://www.six-group.com/dam/download/financial-information/data-center/iso-currrency/lists/list-one.xml
 * Only two-minor-digit currencies; fund units are excluded. Symbols use ICU en_PH.
 * Keep previously supported definitions when updating this snapshot so historical
 * money remains readable. Enablement for new school selections lives in the registry.
 */
final class CurrencyDefinitions
{
    /** @var array<string, array{name: string, symbol: string}> */
    private const DEFINITIONS = [
        'AED' => ['name' => 'UAE Dirham', 'symbol' => 'AED'],
        'AFN' => ['name' => 'Afghani', 'symbol' => 'AFN'],
        'ALL' => ['name' => 'Lek', 'symbol' => 'ALL'],
        'AMD' => ['name' => 'Armenian Dram', 'symbol' => 'AMD'],
        'AOA' => ['name' => 'Kwanza', 'symbol' => 'AOA'],
        'ARS' => ['name' => 'Argentine Peso', 'symbol' => 'ARS'],
        'AUD' => ['name' => 'Australian Dollar', 'symbol' => 'A$'],
        'AWG' => ['name' => 'Aruban Florin', 'symbol' => 'AWG'],
        'AZN' => ['name' => 'Azerbaijan Manat', 'symbol' => 'AZN'],
        'BAM' => ['name' => 'Convertible Mark', 'symbol' => 'BAM'],
        'BBD' => ['name' => 'Barbados Dollar', 'symbol' => 'BBD'],
        'BDT' => ['name' => 'Taka', 'symbol' => 'BDT'],
        'BMD' => ['name' => 'Bermudian Dollar', 'symbol' => 'BMD'],
        'BND' => ['name' => 'Brunei Dollar', 'symbol' => 'BND'],
        'BOB' => ['name' => 'Boliviano', 'symbol' => 'BOB'],
        'BRL' => ['name' => 'Brazilian Real', 'symbol' => 'R$'],
        'BSD' => ['name' => 'Bahamian Dollar', 'symbol' => 'BSD'],
        'BTN' => ['name' => 'Ngultrum', 'symbol' => 'BTN'],
        'BWP' => ['name' => 'Pula', 'symbol' => 'BWP'],
        'BYN' => ['name' => 'Belarusian Ruble', 'symbol' => 'BYN'],
        'BZD' => ['name' => 'Belize Dollar', 'symbol' => 'BZD'],
        'CAD' => ['name' => 'Canadian Dollar', 'symbol' => 'CA$'],
        'CDF' => ['name' => 'Congolese Franc', 'symbol' => 'CDF'],
        'CHF' => ['name' => 'Swiss Franc', 'symbol' => 'CHF'],
        'CNY' => ['name' => 'Yuan Renminbi', 'symbol' => 'CN¥'],
        'COP' => ['name' => 'Colombian Peso', 'symbol' => 'COP'],
        'CRC' => ['name' => 'Costa Rican Colon', 'symbol' => 'CRC'],
        'CUP' => ['name' => 'Cuban Peso', 'symbol' => 'CUP'],
        'CVE' => ['name' => 'Cabo Verde Escudo', 'symbol' => 'CVE'],
        'CZK' => ['name' => 'Czech Koruna', 'symbol' => 'CZK'],
        'DKK' => ['name' => 'Danish Krone', 'symbol' => 'DKK'],
        'DOP' => ['name' => 'Dominican Peso', 'symbol' => 'DOP'],
        'DZD' => ['name' => 'Algerian Dinar', 'symbol' => 'DZD'],
        'EGP' => ['name' => 'Egyptian Pound', 'symbol' => 'EGP'],
        'ERN' => ['name' => 'Nakfa', 'symbol' => 'ERN'],
        'ETB' => ['name' => 'Ethiopian Birr', 'symbol' => 'ETB'],
        'EUR' => ['name' => 'Euro', 'symbol' => '€'],
        'FJD' => ['name' => 'Fiji Dollar', 'symbol' => 'FJD'],
        'FKP' => ['name' => 'Falkland Islands Pound', 'symbol' => 'FKP'],
        'GBP' => ['name' => 'Pound Sterling', 'symbol' => '£'],
        'GEL' => ['name' => 'Lari', 'symbol' => 'GEL'],
        'GHS' => ['name' => 'Ghana Cedi', 'symbol' => 'GHS'],
        'GIP' => ['name' => 'Gibraltar Pound', 'symbol' => 'GIP'],
        'GMD' => ['name' => 'Dalasi', 'symbol' => 'GMD'],
        'GTQ' => ['name' => 'Quetzal', 'symbol' => 'GTQ'],
        'GYD' => ['name' => 'Guyana Dollar', 'symbol' => 'GYD'],
        'HKD' => ['name' => 'Hong Kong Dollar', 'symbol' => 'HK$'],
        'HNL' => ['name' => 'Lempira', 'symbol' => 'HNL'],
        'HTG' => ['name' => 'Gourde', 'symbol' => 'HTG'],
        'HUF' => ['name' => 'Forint', 'symbol' => 'HUF'],
        'IDR' => ['name' => 'Rupiah', 'symbol' => 'IDR'],
        'ILS' => ['name' => 'New Israeli Sheqel', 'symbol' => '₪'],
        'INR' => ['name' => 'Indian Rupee', 'symbol' => '₹'],
        'IRR' => ['name' => 'Iranian Rial', 'symbol' => 'IRR'],
        'JMD' => ['name' => 'Jamaican Dollar', 'symbol' => 'JMD'],
        'KES' => ['name' => 'Kenyan Shilling', 'symbol' => 'KES'],
        'KGS' => ['name' => 'Som', 'symbol' => 'KGS'],
        'KHR' => ['name' => 'Riel', 'symbol' => 'KHR'],
        'KPW' => ['name' => 'North Korean Won', 'symbol' => 'KPW'],
        'KYD' => ['name' => 'Cayman Islands Dollar', 'symbol' => 'KYD'],
        'KZT' => ['name' => 'Tenge', 'symbol' => 'KZT'],
        'LAK' => ['name' => 'Lao Kip', 'symbol' => 'LAK'],
        'LBP' => ['name' => 'Lebanese Pound', 'symbol' => 'LBP'],
        'LKR' => ['name' => 'Sri Lanka Rupee', 'symbol' => 'LKR'],
        'LRD' => ['name' => 'Liberian Dollar', 'symbol' => 'LRD'],
        'LSL' => ['name' => 'Loti', 'symbol' => 'LSL'],
        'MAD' => ['name' => 'Moroccan Dirham', 'symbol' => 'MAD'],
        'MDL' => ['name' => 'Moldovan Leu', 'symbol' => 'MDL'],
        'MGA' => ['name' => 'Malagasy Ariary', 'symbol' => 'MGA'],
        'MKD' => ['name' => 'Denar', 'symbol' => 'MKD'],
        'MMK' => ['name' => 'Kyat', 'symbol' => 'MMK'],
        'MNT' => ['name' => 'Tugrik', 'symbol' => 'MNT'],
        'MOP' => ['name' => 'Pataca', 'symbol' => 'MOP'],
        'MRU' => ['name' => 'Ouguiya', 'symbol' => 'MRU'],
        'MUR' => ['name' => 'Mauritius Rupee', 'symbol' => 'MUR'],
        'MVR' => ['name' => 'Rufiyaa', 'symbol' => 'MVR'],
        'MWK' => ['name' => 'Malawi Kwacha', 'symbol' => 'MWK'],
        'MXN' => ['name' => 'Mexican Peso', 'symbol' => 'MX$'],
        'MYR' => ['name' => 'Malaysian Ringgit', 'symbol' => 'MYR'],
        'MZN' => ['name' => 'Mozambique Metical', 'symbol' => 'MZN'],
        'NAD' => ['name' => 'Namibia Dollar', 'symbol' => 'NAD'],
        'NGN' => ['name' => 'Naira', 'symbol' => 'NGN'],
        'NIO' => ['name' => 'Cordoba Oro', 'symbol' => 'NIO'],
        'NOK' => ['name' => 'Norwegian Krone', 'symbol' => 'NOK'],
        'NPR' => ['name' => 'Nepalese Rupee', 'symbol' => 'NPR'],
        'NZD' => ['name' => 'New Zealand Dollar', 'symbol' => 'NZ$'],
        'PAB' => ['name' => 'Balboa', 'symbol' => 'PAB'],
        'PEN' => ['name' => 'Sol', 'symbol' => 'PEN'],
        'PGK' => ['name' => 'Kina', 'symbol' => 'PGK'],
        'PHP' => ['name' => 'Philippine Peso', 'symbol' => '₱'],
        'PKR' => ['name' => 'Pakistan Rupee', 'symbol' => 'PKR'],
        'PLN' => ['name' => 'Zloty', 'symbol' => 'PLN'],
        'QAR' => ['name' => 'Qatari Rial', 'symbol' => 'QAR'],
        'RON' => ['name' => 'Romanian Leu', 'symbol' => 'RON'],
        'RSD' => ['name' => 'Serbian Dinar', 'symbol' => 'RSD'],
        'RUB' => ['name' => 'Russian Ruble', 'symbol' => 'RUB'],
        'SAR' => ['name' => 'Saudi Riyal', 'symbol' => 'SAR'],
        'SBD' => ['name' => 'Solomon Islands Dollar', 'symbol' => 'SBD'],
        'SCR' => ['name' => 'Seychelles Rupee', 'symbol' => 'SCR'],
        'SDG' => ['name' => 'Sudanese Pound', 'symbol' => 'SDG'],
        'SEK' => ['name' => 'Swedish Krona', 'symbol' => 'SEK'],
        'SGD' => ['name' => 'Singapore Dollar', 'symbol' => 'SGD'],
        'SHP' => ['name' => 'Saint Helena Pound', 'symbol' => 'SHP'],
        'SLE' => ['name' => 'Leone', 'symbol' => 'SLE'],
        'SOS' => ['name' => 'Somali Shilling', 'symbol' => 'SOS'],
        'SRD' => ['name' => 'Surinam Dollar', 'symbol' => 'SRD'],
        'SSP' => ['name' => 'South Sudanese Pound', 'symbol' => 'SSP'],
        'STN' => ['name' => 'Dobra', 'symbol' => 'STN'],
        'SVC' => ['name' => 'El Salvador Colon', 'symbol' => 'SVC'],
        'SYP' => ['name' => 'Syrian Pound', 'symbol' => 'SYP'],
        'SZL' => ['name' => 'Lilangeni', 'symbol' => 'SZL'],
        'THB' => ['name' => 'Baht', 'symbol' => 'THB'],
        'TJS' => ['name' => 'Somoni', 'symbol' => 'TJS'],
        'TMT' => ['name' => 'Turkmenistan New Manat', 'symbol' => 'TMT'],
        'TOP' => ['name' => 'Pa’anga', 'symbol' => 'TOP'],
        'TRY' => ['name' => 'Turkish Lira', 'symbol' => 'TRY'],
        'TTD' => ['name' => 'Trinidad and Tobago Dollar', 'symbol' => 'TTD'],
        'TWD' => ['name' => 'New Taiwan Dollar', 'symbol' => 'NT$'],
        'TZS' => ['name' => 'Tanzanian Shilling', 'symbol' => 'TZS'],
        'UAH' => ['name' => 'Hryvnia', 'symbol' => 'UAH'],
        'USD' => ['name' => 'US Dollar', 'symbol' => '$'],
        'UYU' => ['name' => 'Peso Uruguayo', 'symbol' => 'UYU'],
        'UZS' => ['name' => 'Uzbekistan Sum', 'symbol' => 'UZS'],
        'VED' => ['name' => 'Bolívar Soberano', 'symbol' => 'VED'],
        'VES' => ['name' => 'Bolívar Soberano', 'symbol' => 'VES'],
        'WST' => ['name' => 'Tala', 'symbol' => 'WST'],
        'XCD' => ['name' => 'East Caribbean Dollar', 'symbol' => 'EC$'],
        'XCG' => ['name' => 'Caribbean Guilder', 'symbol' => 'Cg.'],
        'YER' => ['name' => 'Yemeni Rial', 'symbol' => 'YER'],
        'ZAR' => ['name' => 'Rand', 'symbol' => 'ZAR'],
        'ZMW' => ['name' => 'Zambian Kwacha', 'symbol' => 'ZMW'],
        'ZWG' => ['name' => 'Zimbabwe Gold', 'symbol' => 'ZWG'],
    ];

    /** @return list<array{code: string, name: string, symbol: string, decimal_places: int}> */
    public static function all(): array
    {
        $definitions = [];
        foreach (self::DEFINITIONS as $code => $definition) {
            $definitions[] = ['code' => $code, ...$definition, 'decimal_places' => 2];
        }

        return $definitions;
    }

    /** @return array{code: string, name: string, symbol: string, decimal_places: int}|null */
    public static function find(string $code): ?array
    {
        $definition = self::DEFINITIONS[$code] ?? null;

        return $definition === null ? null : ['code' => $code, ...$definition, 'decimal_places' => 2];
    }

    public static function supports(string $code): bool
    {
        return isset(self::DEFINITIONS[$code]);
    }
}
