import { FileText, X } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { BillAttachmentLimits } from '@/types';

export const DEFAULT_BILL_ATTACHMENT_LIMITS: BillAttachmentLimits = {
    max_files: 10,
    max_size_kb: 10240,
    max_batch_kb: 20480,
    accepted_types: [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/webp',
    ],
};

export function formatAttachmentSize(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${Math.ceil(bytes / 1024)} KB`;
    }

    return `${Number((bytes / (1024 * 1024)).toFixed(1))} MB`;
}

interface Props {
    files: File[];
    onChange: (files: File[]) => void;
    existingCount?: number;
    limits?: BillAttachmentLimits;
    disabled?: boolean;
    errors?: Record<string, string | undefined>;
    progress?: number | null;
}

export function BillAttachmentPicker({
    files,
    onChange,
    existingCount = 0,
    limits = DEFAULT_BILL_ATTACHMENT_LIMITS,
    disabled = false,
    errors = {},
    progress,
}: Props) {
    const [selectionError, setSelectionError] = useState('');
    const remaining = Math.max(
        0,
        limits.max_files - existingCount - files.length,
    );
    const maxBytes = limits.max_size_kb * 1024;
    const maxBatchBytes = (limits.max_batch_kb ?? 20480) * 1024;

    const addFiles = (selected: File[]): void => {
        setSelectionError('');

        if (selected.length === 0) {
            return;
        }

        if (selected.length > remaining) {
            setSelectionError(
                `A bill can have up to ${limits.max_files} attachments. You can choose ${remaining} more.`,
            );

            return;
        }

        const oversized = selected.find((file) => file.size > maxBytes);

        if (oversized) {
            setSelectionError(
                `${oversized.name} is too large. Choose files up to ${formatAttachmentSize(maxBytes)} each.`,
            );

            return;
        }

        const batchSize = [...files, ...selected].reduce(
            (total, file) => total + file.size,
            0,
        );

        if (batchSize > maxBatchBytes) {
            setSelectionError(
                `Choose up to ${formatAttachmentSize(maxBatchBytes)} combined per upload. You can add more files after this batch is saved.`,
            );

            return;
        }

        const unsupported = selected.find(
            (file) =>
                !limits.accepted_types.includes(file.type) &&
                !(
                    file.type === '' &&
                    /\.(pdf|jpe?g|png|webp)$/i.test(file.name)
                ),
        );

        if (unsupported) {
            setSelectionError(
                `${unsupported.name} is not supported. Choose a PDF, JPG, PNG or WebP file.`,
            );

            return;
        }

        onChange([...files, ...selected]);
    };

    return (
        <div className="flex min-w-0 flex-col gap-3">
            <div className="flex flex-col gap-2">
                <Label htmlFor="bill-attachments">Choose files</Label>
                <Input
                    id="bill-attachments"
                    type="file"
                    multiple
                    accept={limits.accepted_types.join(',')}
                    disabled={disabled || remaining === 0}
                    aria-describedby="bill-attachments-help bill-attachments-error"
                    aria-invalid={!!selectionError || !!errors.attachments}
                    onChange={(event) => {
                        addFiles(Array.from(event.currentTarget.files ?? []));
                        event.currentTarget.value = '';
                    }}
                />
                <p
                    id="bill-attachments-help"
                    className="text-sm text-muted-foreground"
                >
                    PDF, JPG, PNG or WebP. Up to{' '}
                    {formatAttachmentSize(maxBytes)} each,{' '}
                    {formatAttachmentSize(maxBatchBytes)} combined per upload
                    and {limits.max_files} files per bill. {remaining} slots
                    available.
                </p>
                <div id="bill-attachments-error" role="status">
                    <InputError
                        message={selectionError || errors.attachments}
                    />
                </div>
            </div>

            {files.length > 0 && (
                <ul
                    aria-label="Files ready to upload"
                    className="divide-y rounded-md border"
                >
                    {files.map((file, index) => (
                        <li
                            key={`${file.name}-${file.size}-${index}`}
                            className="flex min-w-0 items-start gap-3 p-3"
                        >
                            <FileText
                                aria-hidden="true"
                                className="mt-0.5 size-4 shrink-0 text-muted-foreground"
                            />
                            <div className="min-w-0 flex-1">
                                <p
                                    className="truncate text-sm font-medium"
                                    title={file.name}
                                >
                                    {file.name}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {formatAttachmentSize(file.size)} · Ready to
                                    upload
                                </p>
                                <InputError
                                    message={errors[`attachments.${index}`]}
                                />
                            </div>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                disabled={disabled}
                                aria-label={`Remove ${file.name} from selection`}
                                onClick={() => {
                                    setSelectionError('');
                                    onChange(
                                        files.filter(
                                            (_, position) => position !== index,
                                        ),
                                    );
                                }}
                            >
                                <X />
                            </Button>
                        </li>
                    ))}
                </ul>
            )}

            {progress !== null && progress !== undefined && (
                <div className="flex flex-col gap-1">
                    <Label htmlFor="bill-attachments-progress">
                        Uploading files: {Math.round(progress)}%
                    </Label>
                    <progress
                        id="bill-attachments-progress"
                        className="h-2 w-full"
                        max={100}
                        value={progress}
                    />
                </div>
            )}
        </div>
    );
}
