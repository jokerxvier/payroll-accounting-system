import { Download, ExternalLink, FileText, Image, Trash2 } from 'lucide-react';
import { formatAttachmentSize } from '@/components/admin/bill-attachment-picker';
import { Button } from '@/components/ui/button';
import {
    download as downloadAttachment,
    show as showAttachment,
} from '@/routes/admin/invoices/attachments';
import type { BillAttachment } from '@/types';

interface Props {
    invoiceId: number;
    attachments: BillAttachment[];
    onRemove?: (attachment: BillAttachment) => void;
    disabled?: boolean;
}

export function BillAttachmentList({
    invoiceId,
    attachments,
    onRemove,
    disabled = false,
}: Props) {
    if (attachments.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                No supplier documents attached.
            </p>
        );
    }

    return (
        <ul
            aria-label="Saved supplier documents"
            className="divide-y rounded-md border"
        >
            {attachments.map((attachment) => {
                const Icon = attachment.mime_type.startsWith('image/')
                    ? Image
                    : FileText;
                const params = {
                    invoice: invoiceId,
                    attachment: attachment.id,
                };

                return (
                    <li
                        key={attachment.id}
                        className="flex min-w-0 flex-col gap-2 p-3 sm:flex-row sm:items-center sm:gap-3"
                    >
                        <div className="flex min-w-0 flex-1 items-start gap-3">
                            <Icon
                                aria-hidden="true"
                                className="mt-0.5 size-4 shrink-0 text-muted-foreground"
                            />
                            <div className="min-w-0 flex-1">
                                <p
                                    className="truncate text-sm font-medium"
                                    title={attachment.name}
                                >
                                    {attachment.name}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {formatAttachmentSize(attachment.size)}
                                </p>
                            </div>
                        </div>
                        <div className="flex shrink-0 flex-wrap items-center gap-1">
                            <Button asChild variant="ghost" size="sm">
                                <a
                                    href={showAttachment(params).url}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    aria-label={`View ${attachment.name}`}
                                >
                                    <ExternalLink />
                                    View
                                </a>
                            </Button>
                            <Button asChild variant="ghost" size="sm">
                                <a
                                    href={downloadAttachment(params).url}
                                    aria-label={`Download ${attachment.name}`}
                                >
                                    <Download />
                                    Download
                                </a>
                            </Button>
                            {attachment.can.delete && onRemove && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    disabled={disabled}
                                    aria-label={`Remove ${attachment.name}`}
                                    onClick={() => onRemove(attachment)}
                                >
                                    <Trash2 />
                                </Button>
                            )}
                        </div>
                    </li>
                );
            })}
        </ul>
    );
}
