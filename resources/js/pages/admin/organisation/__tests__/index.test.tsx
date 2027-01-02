import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, expect, it, vi } from 'vitest';
import { SchoolForm } from '@/components/admin/school-form';
import OrganisationIndex from '@/pages/admin/organisation';

const posted = vi.hoisted(() => vi.fn());
const currencyAvailability = vi.hoisted(() => ({ phpEnabled: true }));

vi.mock('@inertiajs/react', async () => {
    const { useState } = await import('react');

    return {
        Head: () => null,
        usePage: () => ({
            props: {
                currencyOptions: [
                    {
                        code: 'PHP',
                        name: 'Philippine peso',
                        symbol: '₱',
                        decimal_places: 2,
                        is_enabled: currencyAvailability.phpEnabled,
                    },
                    {
                        code: 'AED',
                        name: 'UAE dirham',
                        symbol: 'AED',
                        decimal_places: 2,
                        is_enabled: true,
                    },
                    {
                        code: 'USD',
                        name: 'US dollar',
                        symbol: '$',
                        decimal_places: 2,
                        is_enabled: true,
                    },
                ],
            },
        }),
        Link: ({ children, ...props }: React.ComponentProps<'a'>) => (
            <a {...props}>{children}</a>
        ),
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, update] = useState(initial);

            return {
                data,
                setData: (
                    key: string | ((previous: T) => T),
                    value: unknown,
                ) => {
                    if (typeof key === 'function') {
                        update(key);
                    } else {
                        update((previous) => ({ ...previous, [key]: value }));
                    }
                },
                errors: {},
                processing: false,
                transform: vi.fn(),
                post: (url: string, options: unknown) =>
                    posted(url, data, options),
            };
        },
    };
});

const organisation = {
    name: 'Tenant One',
    registered_name: 'Tenant One LLC',
    tin: null,
    invoice_title: 'sales_invoice' as const,
    tax_id_label: 'TIN' as const,
    business_address: null,
    email: null,
    logo_url: null,
    base_currency: 'PHP' as const,
    currency_display: 'code' as const,
    currency_locked: true,
};
const contribution_settings = {
    rows: [
        {
            code: 'SSS',
            label: 'SSS',
            enabled: true,
            employee_share_paid_by_employer: true,
            currency: 'PHP',
            currency_compatible: true,
        },
    ],
    today: '2026-11-25',
    effective_from: null,
    reason: null,
};

beforeEach(() => {
    posted.mockClear();
    currencyAvailability.phpEnabled = true;
});

it('locks saved currency while retaining display and deduction controls', () => {
    render(
        <OrganisationIndex
            organisation={organisation}
            contribution_settings={contribution_settings}
        />,
    );
    expect(
        screen.getByRole('heading', { level: 1, name: 'Organization' }),
    ).toBeInTheDocument();
    expect(OrganisationIndex.layout.breadcrumbs.at(-1)).toEqual({
        title: 'Organization',
        href: '/admin/organization',
    });
    expect(screen.getByLabelText('Organization currency')).toBeDisabled();
    expect(screen.getByLabelText('Currency display')).not.toBeDisabled();
    expect(screen.getByLabelText('Currency display')).toHaveTextContent(
        'Currency code (PHP 59,000.50)',
    );
    expect(screen.getByRole('switch', { name: 'SSS' })).toBeChecked();
    expect(
        screen.getByLabelText('Employer pays the employee share of SSS'),
    ).toBeChecked();
});

it('submits organisation deduction choices, effective date and reason without altering branding', () => {
    render(
        <OrganisationIndex
            organisation={organisation}
            contribution_settings={contribution_settings}
        />,
    );
    fireEvent.click(screen.getByRole('switch', { name: 'SSS' }));
    expect(
        screen.getByLabelText('Employer pays the employee share of SSS'),
    ).toBeDisabled();
    expect(
        screen.getByLabelText('Employer pays the employee share of SSS'),
    ).not.toBeChecked();
    fireEvent.change(screen.getByLabelText('Reason for deduction changes'), {
        target: { value: 'Employer policy approved' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Save' }));
    expect(posted).toHaveBeenCalledWith(
        '/admin/organization',
        expect.objectContaining({
            registered_name: 'Tenant One LLC',
            base_currency: 'PHP',
            currency_display: 'code',
            disabled_contribution_codes: ['SSS'],
            update_contributions: true,
            employer_paid_contribution_codes: [],
            contributions_effective_from: '2026-11-25',
            contributions_reason: 'Employer policy approved',
        }),
        { forceFormData: true },
    );
});

it('leaves deductions enabled for a different currency and shows the compatibility problem', () => {
    render(
        <OrganisationIndex
            organisation={{
                ...organisation,
                base_currency: 'AED',
                currency_locked: false,
            }}
            contribution_settings={contribution_settings}
        />,
    );
    expect(screen.getByRole('switch', { name: 'SSS' })).toBeChecked();
    expect(screen.getByRole('alert')).toHaveTextContent('SSS (PHP)');
    fireEvent.click(screen.getByRole('switch', { name: 'SSS' }));
    expect(screen.queryByRole('alert')).not.toBeInTheDocument();
});

it('does not silently switch deductions off when the currency changes', async () => {
    render(
        <OrganisationIndex
            organisation={{ ...organisation, currency_locked: false }}
            contribution_settings={contribution_settings}
        />,
    );
    fireEvent.keyDown(screen.getByLabelText('Organization currency'), {
        key: 'ArrowDown',
    });
    fireEvent.click(
        await screen.findByRole('option', { name: 'AED — UAE dirham' }),
    );
    expect(screen.getByLabelText('Currency display')).toHaveTextContent(
        'Currency code (AED 59,000.50)',
    );
    expect(screen.getByRole('switch', { name: 'SSS' })).toBeChecked();
    expect(screen.getByRole('alert')).toHaveTextContent('SSS (PHP)');
});

it('uses the organisation currency in the symbol display example', () => {
    render(
        <OrganisationIndex
            organisation={{
                ...organisation,
                base_currency: 'USD',
                currency_display: 'symbol',
            }}
            contribution_settings={contribution_settings}
        />,
    );
    expect(screen.getByLabelText('Currency display')).toHaveTextContent(
        'Currency symbol ($59,000.50)',
    );
});

it('includes the selected currency when creating an organisation', async () => {
    render(<SchoolForm mode={{ kind: 'create' }} />);
    fireEvent.keyDown(screen.getByLabelText('Organization currency'), {
        key: 'ArrowDown',
    });
    fireEvent.click(
        await screen.findByRole('option', { name: 'AED — UAE dirham' }),
    );
    fireEvent.click(screen.getByRole('button', { name: 'Create school' }));
    expect(posted).toHaveBeenCalledWith(
        '/admin/schools',
        expect.objectContaining({ base_currency: 'AED' }),
        expect.anything(),
    );
});

it('starts new schools with an enabled currency when PHP is disabled', () => {
    currencyAvailability.phpEnabled = false;
    render(<SchoolForm mode={{ kind: 'create' }} />);
    expect(screen.getByLabelText('Organization currency')).toHaveTextContent(
        'AED — UAE dirham',
    );
    fireEvent.click(screen.getByRole('button', { name: 'Create school' }));
    expect(posted).toHaveBeenCalledWith(
        '/admin/schools',
        expect.objectContaining({ base_currency: 'AED' }),
        expect.anything(),
    );
});

it('shows scheduled policies without replacing the active deduction switches', () => {
    render(
        <OrganisationIndex
            organisation={organisation}
            contribution_settings={{
                ...contribution_settings,
                upcoming_policies: [
                    {
                        id: 5,
                        effective_from: '2027-01-01',
                        reason: 'Next year policy',
                        disabled_codes: ['SSS'],
                        employer_paid_codes: [],
                    },
                ],
            }}
        />,
    );
    expect(screen.getByRole('switch', { name: 'SSS' })).toBeChecked();
    expect(
        screen.getByRole('heading', { name: 'Scheduled deduction changes' }),
    ).toBeInTheDocument();
    expect(screen.getByText('Effective 2027-01-01')).toBeInTheDocument();
    expect(screen.getByText('Disabled deductions: SSS')).toBeInTheDocument();
    expect(screen.getByText('Next year policy')).toBeInTheDocument();
});
