import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, expect, it, vi } from 'vitest';
import { CurrencySelect } from '@/components/currency-select';
import type { CurrencyOption } from '@/types/currency';

const shared = vi.hoisted(() => ({ currencyOptions: [] as CurrencyOption[] }));
vi.mock('@inertiajs/react', () => ({ usePage: () => ({ props: shared }) }));

beforeEach(() => {
    shared.currencyOptions = [
        {
            code: 'EUR',
            name: 'Euro',
            symbol: '€',
            decimal_places: 2,
            is_enabled: true,
        },
        {
            code: 'GBP',
            name: 'Pound sterling',
            symbol: '£',
            decimal_places: 2,
            is_enabled: true,
        },
        {
            code: 'PHP',
            name: 'Philippine peso',
            symbol: '₱',
            decimal_places: 2,
            is_enabled: false,
        },
    ];
});

it('uses enabled registered options and supports currencies beyond the original three', async () => {
    const onChange = vi.fn();
    render(<CurrencySelect value="EUR" onChange={onChange} />);
    expect(screen.getByRole('combobox')).toHaveTextContent('EUR — Euro');
    fireEvent.keyDown(screen.getByRole('combobox'), { key: 'ArrowDown' });
    expect(
        screen.queryByRole('option', { name: /PHP/ }),
    ).not.toBeInTheDocument();
    fireEvent.click(
        await screen.findByRole('option', { name: 'GBP — Pound sterling' }),
    );
    expect(onChange).toHaveBeenCalledWith('GBP');
});

it('retains the disabled current currency visibly without offering it as a new selection', async () => {
    render(<CurrencySelect value="PHP" onChange={vi.fn()} />);
    expect(screen.getByRole('combobox')).toHaveTextContent(
        'PHP — Philippine peso (disabled · current)',
    );
    fireEvent.keyDown(screen.getByRole('combobox'), { key: 'ArrowDown' });
    expect(await screen.findByRole('option', { name: /PHP/ })).toHaveAttribute(
        'aria-disabled',
        'true',
    );
    expect(
        screen.getByRole('option', { name: 'EUR — Euro' }),
    ).not.toHaveAttribute('aria-disabled', 'true');
});

it('keeps an unknown historical code readable without inventing selectable currencies', async () => {
    shared.currencyOptions = [];
    render(<CurrencySelect value="CAD" onChange={vi.fn()} />);
    expect(screen.getByRole('combobox')).toHaveTextContent('CAD (current)');
    fireEvent.keyDown(screen.getByRole('combobox'), { key: 'ArrowDown' });
    expect(
        await screen.findByRole('option', { name: 'CAD (current)' }),
    ).toHaveAttribute('aria-disabled', 'true');
    expect(screen.getAllByRole('option')).toHaveLength(1);
});

it('keeps a locked school selector disabled with its current currency visible', () => {
    render(<CurrencySelect value="EUR" onChange={vi.fn()} disabled />);
    expect(screen.getByRole('combobox')).toBeDisabled();
    expect(screen.getByRole('combobox')).toHaveTextContent('EUR — Euro');
});

it('shows a clear empty state when there are no enabled options or current currency', () => {
    shared.currencyOptions = [];
    render(<CurrencySelect value="" onChange={vi.fn()} />);
    expect(screen.getByRole('combobox')).toBeDisabled();
    expect(screen.getByRole('combobox')).toHaveTextContent(
        'No enabled currencies',
    );
});
