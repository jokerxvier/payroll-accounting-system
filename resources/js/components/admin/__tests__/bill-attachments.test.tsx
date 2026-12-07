import { act, fireEvent, render, screen, within } from '@testing-library/react';
import { useState } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { BillAttachmentPicker } from '@/components/admin/bill-attachment-picker';
import { BillAttachments } from '@/components/admin/bill-attachments';
import { InvoiceForm } from '@/components/admin/invoice-form';
import type {
    BillAttachment,
    InvoiceEditable,
    InvoiceFormOptions,
} from '@/types';

const post = vi.fn();
const put = vi.fn();
const remove = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const { useRef, useState: useInnerState } = await import('react');

    return {
        Link: ({ children, href, ...props }: React.ComponentProps<'a'>) => (
            <a href={href} {...props}>
                {children}
            </a>
        ),
        router: { delete: (...args: unknown[]) => remove(...args) },
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setData] = useInnerState(initial);
            const [errors, setErrors] = useInnerState<Record<string, string>>(
                {},
            );
            const [processing, setProcessing] = useInnerState(false);
            const transform = useRef<(value: T) => unknown>((value) => value);

            return {
                data,
                errors,
                processing,
                progress: processing ? { percentage: 45 } : null,
                setData: (
                    key: keyof T | ((previous: T) => T),
                    value?: T[keyof T],
                ) => {
                    if (typeof key === 'function') {
                        setData(key);
                    } else {
                        setData((previous) => ({ ...previous, [key]: value }));
                    }
                },
                transform: (callback: (value: T) => unknown) => {
                    transform.current = callback;
                },
                clearErrors: () => setErrors({}),
                reset: (...keys: (keyof T)[]) =>
                    setData((previous) => {
                        const next = { ...previous };
                        keys.forEach((key) => {
                            next[key] = initial[key];
                        });

                        return next;
                    }),
                post: (
                    url: string,
                    options: {
                        onSuccess?: () => void;
                        onError?: () => void;
                        onFinish?: () => void;
                    },
                ) => {
                    setProcessing(true);
                    post(url, transform.current(data), {
                        ...options,
                        onSuccess: () => {
                            options.onSuccess?.();
                            setProcessing(false);
                        },
                        onError: (next: Record<string, string>) => {
                            setErrors(next);
                            options.onError?.();
                            setProcessing(false);
                        },
                        onFinish: () => {
                            options.onFinish?.();
                            setProcessing(false);
                        },
                    });
                },
                put: (url: string, options: unknown) =>
                    put(url, transform.current(data), options),
            };
        },
    };
});

vi.mock('sonner', () => ({ toast: { error: vi.fn(), success: vi.fn() } }));

const attachment: BillAttachment = {
    id: 3,
    name: 'supplier-invoice.pdf',
    mime_type: 'application/pdf',
    size: 1024,
    created_at: '2026-11-29T12:00:00Z',
    can: { delete: true },
};

function file(
    name = 'receipt.pdf',
    type = 'application/pdf',
    size = 1024,
): File {
    const result = new File(['supplier receipt'], name, { type });
    Object.defineProperty(result, 'size', { value: size });

    return result;
}

function choose(files: File[]): void {
    fireEvent.change(screen.getByLabelText('Choose files'), {
        target: { files },
    });
}

function Picker({ existingCount = 0 }: { existingCount?: number }) {
    const [files, setFiles] = useState<File[]>([]);

    return (
        <BillAttachmentPicker
            files={files}
            onChange={setFiles}
            existingCount={existingCount}
        />
    );
}

const bill: InvoiceEditable = {
    id: 12,
    type: 'purchase',
    contact_id: 7,
    lms_student_id: null,
    reference: 'SUPPLIER-001',
    issue_date: '2026-11-29',
    due_date: '2026-12-06',
    is_vat_inclusive: false,
    notes: null,
    terms: null,
    lines: [
        {
            description: 'Supplies',
            quantity: '1',
            unit_price_centavos: 100000,
            account_id: 14,
            tax_rate_id: null,
        },
    ],
    attachments: [attachment],
    can: { upload_attachments: true },
};

const formOptions: InvoiceFormOptions = {
    contactOptions: [{ id: 7, name: 'Demo Supplier', tin: null }],
    accountOptions: [
        {
            id: 14,
            code: '5100',
            name: 'Supplies',
            type: 'expense',
            normal_balance: 'debit',
        },
    ],
    taxRateOptions: [],
};

beforeEach(() => {
    post.mockClear();
    put.mockClear();
    remove.mockClear();
});

describe('choosing supplier documents', () => {
    it('lists selected PDF and image files and removes a pending selection', () => {
        render(<Picker />);
        choose([file(), file('photo.png', 'image/png')]);

        expect(screen.getByText('receipt.pdf')).toBeInTheDocument();
        expect(screen.getByText('photo.png')).toBeInTheDocument();
        expect(screen.getByLabelText('Choose files')).toHaveValue('');
        fireEvent.click(
            screen.getByRole('button', {
                name: 'Remove receipt.pdf from selection',
            }),
        );
        expect(screen.queryByText('receipt.pdf')).not.toBeInTheDocument();
        expect(screen.getByText('photo.png')).toBeInTheDocument();
    });

    it('counts saved files towards the bill limit without discarding previous selections', () => {
        render(<Picker existingCount={8} />);
        choose([file()]);
        choose([file('second.pdf'), file('third.pdf')]);

        expect(screen.getByText(/You can choose 1 more/)).toBeInTheDocument();
        expect(screen.getByText('receipt.pdf')).toBeInTheDocument();
        expect(screen.queryByText('second.pdf')).not.toBeInTheDocument();
    });

    it.each([
        [
            'too large',
            file('large.pdf', 'application/pdf', 10 * 1024 * 1024 + 1),
        ],
        [
            'not supported',
            file(
                'sheet.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ),
        ],
    ])('rejects a file that is %s', (message, selected) => {
        render(<Picker />);
        choose([selected]);
        expect(screen.getByText(new RegExp(message))).toBeInTheDocument();
        expect(
            screen.queryByRole('list', { name: 'Files ready to upload' }),
        ).not.toBeInTheDocument();
        expect(screen.getByLabelText('Choose files')).toHaveAttribute(
            'aria-invalid',
            'true',
        );
    });

    it('limits the total upload size while retaining the earlier batch selection', () => {
        render(<Picker />);
        choose([file('first.pdf', 'application/pdf', 10 * 1024 * 1024)]);
        choose([
            file('second.pdf', 'application/pdf', 10 * 1024 * 1024),
            file('third.pdf'),
        ]);

        expect(
            screen.getByText(/Choose up to 20 MB combined per upload/),
        ).toBeInTheDocument();
        expect(screen.getByText('first.pdf')).toBeInTheDocument();
        expect(screen.queryByText('second.pdf')).not.toBeInTheDocument();
    });
});

describe('bill creation and editing', () => {
    it('submits chosen files with a new bill', () => {
        const selected = file();
        render(
            <InvoiceForm
                mode={{ kind: 'create', type: 'purchase' }}
                {...formOptions}
            />,
        );
        choose([selected]);
        fireEvent.click(
            screen.getByRole('button', { name: 'Save draft bill' }),
        );

        expect(post).toHaveBeenCalledWith(
            '/admin/invoices',
            expect.objectContaining({
                type: 'purchase',
                attachments: [selected],
            }),
            expect.objectContaining({ forceFormData: true }),
        );
    });

    it('appends attachments to an edited bill using a multipart POST with method override', () => {
        const selected = file('photo.jpg', 'image/jpeg');
        render(
            <InvoiceForm
                mode={{ kind: 'edit', invoice: bill }}
                {...formOptions}
            />,
        );
        choose([selected]);
        fireEvent.click(screen.getByRole('button', { name: 'Save draft' }));

        expect(post).toHaveBeenCalledWith(
            '/admin/invoices/12',
            expect.objectContaining({
                _method: 'put',
                attachments: [selected],
                reference: 'SUPPLIER-001',
            }),
            expect.objectContaining({ forceFormData: true }),
        );
        expect(put).not.toHaveBeenCalled();
        expect(
            screen.getByRole('link', { name: 'View supplier-invoice.pdf' }),
        ).toHaveAttribute('href', '/admin/invoices/12/attachments/3');
        expect(
            screen.queryByRole('button', {
                name: 'Remove supplier-invoice.pdf',
            }),
        ).not.toBeInTheDocument();
    });

    it('keeps an edit without files on the regular update path', () => {
        render(
            <InvoiceForm
                mode={{ kind: 'edit', invoice: bill }}
                {...formOptions}
            />,
        );
        fireEvent.click(screen.getByRole('button', { name: 'Save draft' }));

        expect(put).toHaveBeenCalledWith(
            '/admin/invoices/12',
            expect.objectContaining({ attachments: [] }),
            expect.any(Object),
        );
        expect(post).not.toHaveBeenCalled();
    });

    it('does not offer supplier documents on sales invoices', () => {
        render(
            <InvoiceForm
                mode={{ kind: 'create', type: 'sales' }}
                {...formOptions}
            />,
        );
        expect(
            screen.queryByText('Supplier documents'),
        ).not.toBeInTheDocument();
        expect(screen.queryByLabelText('Choose files')).not.toBeInTheDocument();
    });
});

describe('saved bill attachments', () => {
    it('opens private previews and downloads while respecting view-only permissions', () => {
        render(
            <BillAttachments
                invoiceId={12}
                attachments={[{ ...attachment, can: { delete: false } }]}
                canUpload={false}
            />,
        );

        expect(
            screen.getByRole('link', { name: 'View supplier-invoice.pdf' }),
        ).toHaveAttribute('href', '/admin/invoices/12/attachments/3');
        expect(
            screen.getByRole('link', { name: 'View supplier-invoice.pdf' }),
        ).toHaveAttribute('target', '_blank');
        expect(
            screen.getByRole('link', { name: 'Download supplier-invoice.pdf' }),
        ).toHaveAttribute('href', '/admin/invoices/12/attachments/3/download');
        expect(
            screen.queryByRole('button', {
                name: 'Remove supplier-invoice.pdf',
            }),
        ).not.toBeInTheDocument();
        expect(screen.queryByLabelText('Choose files')).not.toBeInTheDocument();
    });

    it('uploads separately, shows progress and clears the selection after success', () => {
        const selected = file();
        render(
            <BillAttachments
                invoiceId={12}
                attachments={[attachment]}
                canUpload
            />,
        );
        choose([selected]);
        fireEvent.click(screen.getByRole('button', { name: 'Upload files' }));

        expect(post).toHaveBeenCalledWith(
            '/admin/invoices/12/attachments',
            { attachments: [selected] },
            expect.objectContaining({
                forceFormData: true,
                preserveScroll: true,
            }),
        );
        expect(screen.getByRole('progressbar')).toHaveAttribute('value', '45');
        expect(
            screen.getByRole('button', { name: 'Uploading…' }),
        ).toBeDisabled();

        const options = post.mock.calls[0][2] as { onSuccess: () => void };
        act(() => options.onSuccess());
        expect(
            screen.queryByRole('list', { name: 'Files ready to upload' }),
        ).not.toBeInTheDocument();
        choose([selected]);
        expect(screen.getByText('receipt.pdf')).toBeInTheDocument();
    });

    it('shows a server file error beside the selected file for correction', () => {
        render(<BillAttachments invoiceId={12} attachments={[]} canUpload />);
        choose([file()]);
        fireEvent.click(screen.getByRole('button', { name: 'Upload files' }));
        const options = post.mock.calls[0][2] as {
            onError: (errors: Record<string, string>) => void;
        };
        act(() =>
            options.onError({
                'attachments.0': 'This file is not a valid PDF.',
            }),
        );

        expect(
            within(
                screen.getByRole('list', { name: 'Files ready to upload' }),
            ).getByText('This file is not a valid PDF.'),
        ).toBeInTheDocument();
        expect(screen.getByText('receipt.pdf')).toBeInTheDocument();
    });

    it('confirms removal and leaves the file alone when cancelled', () => {
        render(
            <BillAttachments
                invoiceId={12}
                attachments={[attachment]}
                canUpload
            />,
        );
        fireEvent.click(
            screen.getByRole('button', { name: 'Remove supplier-invoice.pdf' }),
        );
        expect(remove).not.toHaveBeenCalled();
        fireEvent.click(screen.getByRole('button', { name: 'Cancel' }));
        expect(remove).not.toHaveBeenCalled();
        fireEvent.click(
            screen.getByRole('button', { name: 'Remove supplier-invoice.pdf' }),
        );
        fireEvent.click(
            screen.getByRole('button', { name: 'Remove attachment' }),
        );
        expect(remove).toHaveBeenCalledWith(
            '/admin/invoices/12/attachments/3',
            expect.objectContaining({ preserveScroll: true }),
        );
    });
});
