import { router, useForm } from '@inertiajs/react';
import { Paperclip, Upload } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { BillAttachmentList } from '@/components/admin/bill-attachment-list';
import { BillAttachmentPicker } from '@/components/admin/bill-attachment-picker';
import InputError from '@/components/input-error';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    destroy as destroyAttachment,
    store as storeAttachments,
} from '@/routes/admin/invoices/attachments';
import type { BillAttachment, BillAttachmentLimits } from '@/types';

interface Props {
    invoiceId: number;
    attachments?: BillAttachment[];
    limits?: BillAttachmentLimits;
    canUpload: boolean;
}

export function BillAttachments({
    invoiceId,
    attachments = [],
    limits,
    canUpload,
}: Props) {
    const form = useForm<{ attachments: File[] }>({ attachments: [] });
    const [pendingRemoval, setPendingRemoval] = useState<BillAttachment | null>(
        null,
    );
    const [removing, setRemoving] = useState(false);
    const [removalError, setRemovalError] = useState('');

    const upload = (event: FormEvent): void => {
        event.preventDefault();

        if (
            !canUpload ||
            form.processing ||
            form.data.attachments.length === 0
        ) {
            return;
        }

        form.post(storeAttachments({ invoice: invoiceId }).url, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.reset('attachments');
                form.clearErrors();
            },
        });
    };

    const remove = (): void => {
        if (pendingRemoval === null || removing) {
            return;
        }

        setRemoving(true);
        setRemovalError('');
        router.delete(
            destroyAttachment({
                invoice: invoiceId,
                attachment: pendingRemoval.id,
            }).url,
            {
                preserveScroll: true,
                onSuccess: () => setPendingRemoval(null),
                onError: (errors) =>
                    setRemovalError(
                        errors.attachments ??
                            'The attachment could not be removed. Refresh the bill and try again.',
                    ),
                onFinish: () => setRemoving(false),
            },
        );
    };

    return (
        <>
            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2">
                        <Paperclip className="size-4" />
                        Supplier documents
                    </CardTitle>
                    <CardDescription>
                        Keep the supplier’s PDF or receipt images with this
                        bill.
                    </CardDescription>
                </CardHeader>
                <CardContent className="flex flex-col gap-5">
                    <BillAttachmentList
                        invoiceId={invoiceId}
                        attachments={attachments}
                        disabled={form.processing || removing}
                        onRemove={(attachment) => {
                            setRemovalError('');
                            setPendingRemoval(attachment);
                        }}
                    />
                    {canUpload && (
                        <form
                            onSubmit={upload}
                            className="flex flex-col items-start gap-4"
                        >
                            <div className="w-full min-w-0">
                                <BillAttachmentPicker
                                    files={form.data.attachments}
                                    onChange={(files) => {
                                        form.setData('attachments', files);
                                        form.clearErrors();
                                    }}
                                    existingCount={attachments.length}
                                    limits={limits}
                                    disabled={form.processing || removing}
                                    errors={form.errors}
                                    progress={form.progress?.percentage}
                                />
                            </div>
                            <Button
                                type="submit"
                                variant="outline"
                                disabled={
                                    form.processing ||
                                    removing ||
                                    form.data.attachments.length === 0
                                }
                            >
                                <Upload />
                                {form.processing
                                    ? 'Uploading…'
                                    : 'Upload files'}
                            </Button>
                        </form>
                    )}
                </CardContent>
            </Card>

            <AlertDialog
                open={pendingRemoval !== null}
                onOpenChange={(open) => {
                    if (!open && !removing) {
                        setPendingRemoval(null);
                    }
                }}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Remove attachment?</AlertDialogTitle>
                        <AlertDialogDescription>
                            Remove {pendingRemoval?.name} from this draft bill?
                            The bill’s amounts and accounting entries stay
                            unchanged.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <InputError message={removalError} />
                    <AlertDialogFooter>
                        <AlertDialogCancel disabled={removing}>
                            Cancel
                        </AlertDialogCancel>
                        <AlertDialogAction
                            variant="destructive"
                            disabled={removing}
                            onClick={(event) => {
                                event.preventDefault();
                                remove();
                            }}
                        >
                            {removing ? 'Removing…' : 'Remove attachment'}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </>
    );
}
