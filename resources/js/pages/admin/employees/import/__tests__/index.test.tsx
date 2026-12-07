import { render, screen } from '@testing-library/react';
import { expect, it, vi } from 'vitest';
import EmployeesImportIndex from '@/pages/admin/employees/import/index';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children, ...props }: React.ComponentProps<'a'>) => (
        <a {...props}>{children}</a>
    ),
    useForm: (data: Record<string, unknown>) => ({
        data,
        setData: vi.fn(),
        post: vi.fn(),
        processing: false,
        errors: {},
    }),
}));

it.each(['PHP', 'AED', 'USD'])(
    'shows salary preview changes in %s with their fractional amounts',
    (currency) => {
        render(
            <EmployeesImportIndex
                currency={currency}
                token="preview"
                parsed={[
                    {
                        row_number: 2,
                        lms_staff_id: 1,
                        profile_exists: true,
                        full_name: 'Sample employee',
                        changes: {
                            basic_salary_centavos: { from: 0, to: 5_900_050 },
                        },
                        errors: [],
                    },
                ]}
            />,
        );
        expect(screen.getByText(`Salary (${currency})`)).toBeInTheDocument();
        expect(screen.getByText(`${currency} 59,000.50`)).toBeInTheDocument();
        expect(screen.getByText(`${currency} 0.00`)).toBeInTheDocument();
        expect(screen.queryByText('5900050')).not.toBeInTheDocument();
        expect(
            screen.getByText(/Older templates still use centavos/),
        ).toBeInTheDocument();
    },
);
