import { fireEvent, render, screen, within } from '@testing-library/react';
import { beforeEach, expect, it, vi } from 'vitest';
import CurrenciesIndex from '@/pages/admin/currencies';
import type { CurrenciesIndexProps } from '@/types/currency';

const mocks = vi.hoisted(() => ({
    post: vi.fn(),
    patch: vi.fn(),
    errors: {} as Record<string, string>,
}));

vi.mock('@inertiajs/react', async () => {
    const { useState } = await import('react');

    return {
        Head: () => null,
        router: { patch: mocks.patch },
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setData] = useState(initial);

            return {
                data,
                setData: (key: string, value: unknown) =>
                    setData((previous) => ({ ...previous, [key]: value })),
                errors: mocks.errors,
                processing: false,
                clearErrors: vi.fn(),
                post: (url: string, options: unknown) =>
                    mocks.post(url, data, options),
            };
        },
    };
});

const props: CurrenciesIndexProps = {
    currencies: [
        {
            id: 1,
            code: 'PHP',
            name: 'Philippine peso',
            symbol: '₱',
            decimal_places: 2,
            is_enabled: true,
            schools_count: 4,
        },
        {
            id: 2,
            code: 'EUR',
            name: 'Euro',
            symbol: '€',
            decimal_places: 2,
            is_enabled: false,
            schools_count: 2,
        },
    ],
    availableCurrencies: [
        { code: 'GBP', name: 'Pound sterling', symbol: '£', decimal_places: 2 },
        {
            code: 'CAD',
            name: 'Canadian dollar',
            symbol: '$',
            decimal_places: 2,
        },
    ],
    can: { create: true, update: true },
};

beforeEach(() => {
    vi.clearAllMocks();
    mocks.errors = {};
});

it('shows usage, status and the school currency protections, and filters by name', () => {
    render(<CurrenciesIndex {...props} />);
    expect(screen.getByRole('alert')).toHaveTextContent(
        'Schools already using it continue unchanged',
    );
    expect(screen.getByRole('alert')).toHaveTextContent('currency still locks');
    const php = screen.getByText('PHP').closest('tr')!;
    expect(within(php).getByText('4')).toBeInTheDocument();
    expect(within(php).getByText('Enabled')).toBeInTheDocument();
    expect(within(php).getByText('2 decimal places')).toBeInTheDocument();
    fireEvent.change(screen.getByLabelText('Search currencies'), {
        target: { value: 'euro' },
    });
    expect(screen.getByText('EUR')).toBeInTheDocument();
    expect(screen.queryByText('PHP')).not.toBeInTheDocument();
});

it('searches the approved catalog and submits only the code and enabled choice', async () => {
    render(<CurrenciesIndex {...props} />);
    fireEvent.click(screen.getByRole('button', { name: 'Add currency' }));
    const dialog = screen.getByRole('dialog');
    expect(
        within(dialog).getByRole('button', { name: 'Add currency' }),
    ).toBeDisabled();
    fireEvent.click(within(dialog).getByRole('combobox', { name: 'Currency' }));
    fireEvent.change(screen.getByLabelText('Search available currencies'), {
        target: { value: 'pound' },
    });
    expect(
        screen.queryByRole('option', { name: 'CAD — Canadian dollar' }),
    ).not.toBeInTheDocument();
    fireEvent.click(
        await screen.findByRole('option', { name: 'GBP — Pound sterling' }),
    );
    expect(
        within(dialog).getByText('Symbol: £. Precision: 2 decimal places.'),
    ).toBeInTheDocument();
    fireEvent.click(
        within(dialog).getByRole('switch', {
            name: 'Enable for new selections',
        }),
    );
    fireEvent.click(
        within(dialog).getByRole('button', { name: 'Add currency' }),
    );
    expect(mocks.post).toHaveBeenCalledWith(
        '/admin/currencies',
        { code: 'GBP', is_enabled: false },
        expect.objectContaining({ preserveScroll: true }),
    );
});

it.each([
    ['Disable PHP', 1, false],
    ['Enable EUR', 2, true],
])('sends the correct availability change for %s', (label, id, isEnabled) => {
    render(<CurrenciesIndex {...props} />);
    fireEvent.click(screen.getByRole('button', { name: label }));
    expect(mocks.patch).toHaveBeenCalledWith(
        `/admin/currencies/${id}`,
        { is_enabled: isEnabled },
        expect.objectContaining({ preserveScroll: true }),
    );
    expect(screen.getByRole('button', { name: label })).toBeDisabled();
});

it('hides mutations when permissions are absent and handles an exhausted approved catalog', () => {
    const { rerender } = render(
        <CurrenciesIndex {...props} can={{ create: false, update: false }} />,
    );
    expect(
        screen.queryByRole('button', { name: 'Add currency' }),
    ).not.toBeInTheDocument();
    expect(
        screen.queryByRole('button', { name: 'Disable PHP' }),
    ).not.toBeInTheDocument();
    rerender(<CurrenciesIndex {...props} availableCurrencies={[]} />);
    expect(screen.getByRole('button', { name: 'Add currency' })).toBeDisabled();
});

it('shows a rejected currency inline for correction', () => {
    mocks.errors = { code: 'This currency has already been added.' };
    render(<CurrenciesIndex {...props} />);
    fireEvent.click(screen.getByRole('button', { name: 'Add currency' }));
    expect(
        screen.getByText('This currency has already been added.'),
    ).toBeInTheDocument();
    expect(screen.getByRole('combobox', { name: 'Currency' })).toHaveAttribute(
        'aria-invalid',
        'true',
    );
});
