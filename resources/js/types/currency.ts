export type CurrencyCode = string;
export type CurrencyDisplay = 'code' | 'symbol' | 'hidden';

export interface CurrencyDefinition {
    code: CurrencyCode;
    name: string;
    symbol: string;
    decimal_places: 2;
}

export interface CurrencyOption extends CurrencyDefinition {
    is_enabled: boolean;
}

export interface CurrencyRow extends CurrencyOption {
    id: number;
    schools_count: number;
}

export interface CurrenciesIndexProps {
    currencies: CurrencyRow[];
    availableCurrencies: CurrencyDefinition[];
    can: { create: boolean; update: boolean };
}

export interface CurrencySettings {
    code: CurrencyCode;
    display: CurrencyDisplay;
}
