import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Download, RefreshCw } from 'lucide-react';
import { ContactStatementBody } from '@/components/admin/contact-statement-body';
import { ContactStatementEmail } from '@/components/admin/contact-statement-email';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/format-date';
import { show as contactShow } from '@/routes/admin/contacts';
import { download, index } from '@/routes/admin/reports/contact-statements';
import type { ContactStatementShowProps } from '@/types/contact-statement';

export default function ContactStatementShow({
    statement,
    can,
}: ContactStatementShowProps) {
    const report = statement.snapshot;
    const previewUrl = index({
        query: {
            contact_id: report.contact.id,
            type: statement.type,
            from: statement.from,
            to: statement.to,
        },
    }).url;

    return (
        <>
            <Head title={`${statement.number} — ${report.contact.name}`} />
            <PageContainer>
                <PageHeader
                    className="min-w-0 [&_h1]:wrap-anywhere [&>div]:min-w-0 [&>div>div]:min-w-0"
                    title={report.contact.name}
                    description={`${statement.type === 'customer' ? 'Customer' : 'Supplier'} statement · ${formatDate(statement.from)} – ${formatDate(statement.to)} · Amounts in ${report.currency}`}
                    actions={
                        <Button asChild variant="outline">
                            <Link
                                href={
                                    contactShow({ contact: report.contact.id })
                                        .url
                                }
                            >
                                <ArrowLeft className="mr-2 size-4" />
                                Back to contact
                            </Link>
                        </Button>
                    }
                />
                <section
                    className="flex flex-col gap-4"
                    aria-labelledby="saved-statement-reference"
                >
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                        <div className="flex min-w-0 flex-col gap-2">
                            <div className="flex flex-wrap items-center gap-3">
                                <h2
                                    id="saved-statement-reference"
                                    className="font-serif text-xl wrap-anywhere"
                                >
                                    {statement.number}
                                </h2>
                                <Badge variant="secondary">Saved</Badge>
                            </div>
                            <p className="text-sm wrap-anywhere text-muted-foreground">
                                Saved {formatDate(statement.issued_at)}
                                {statement.issued_by
                                    ? ` by ${statement.issued_by}`
                                    : ''}
                            </p>
                        </div>
                        {can.download && (
                            <div className="flex flex-wrap items-center gap-2 print:hidden">
                                <Button asChild>
                                    <a
                                        href={
                                            download({
                                                statement: statement.id,
                                                format: 'pdf',
                                            }).url
                                        }
                                    >
                                        <Download className="mr-2 size-4" />
                                        Download PDF
                                    </a>
                                </Button>
                                <Button asChild variant="outline">
                                    <a
                                        href={
                                            download({
                                                statement: statement.id,
                                                format: 'xlsx',
                                            }).url
                                        }
                                    >
                                        Download Excel
                                    </a>
                                </Button>
                            </div>
                        )}
                    </div>
                    <Alert>
                        <AlertTitle>Saved statement</AlertTitle>
                        <AlertDescription>
                            This is the copy saved at issue. Its figures and
                            downloaded files stay unchanged, even when later
                            transactions are added.
                        </AlertDescription>
                    </Alert>
                </section>
                <ContactStatementEmail
                    statement={statement}
                    canSend={can.send}
                />
                <ContactStatementBody report={report} showIdentity={false} />
                <div className="flex flex-col gap-3 border-t pt-5 sm:flex-row sm:items-center sm:justify-between print:hidden">
                    <p className="max-w-prose text-sm text-muted-foreground">
                        Need an updated account? Prepare a new preview for the
                        same contact and dates. This saved copy will be kept.
                    </p>
                    <Button asChild variant="outline">
                        <Link href={previewUrl}>
                            <RefreshCw className="mr-2 size-4" />
                            Regenerate preview
                        </Link>
                    </Button>
                </div>
            </PageContainer>
        </>
    );
}

ContactStatementShow.layout = {
    breadcrumbs: [
        { title: 'Statements', href: index().url },
        { title: 'Saved statement', href: '#' },
    ],
};
