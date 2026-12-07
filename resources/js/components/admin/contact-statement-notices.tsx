import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import type { ContactStatementPreview } from '@/types/contact-statement';

export function ContactStatementNotices({
    report,
}: {
    report: ContactStatementPreview;
}) {
    return (
        <>
            {report.blocking_errors.length > 0 && (
                <Alert variant="destructive">
                    <AlertTitle>History needs review before saving</AlertTitle>
                    <AlertDescription>
                        <p>
                            This preview may be incomplete. Resolve these issues
                            before saving a statement.
                        </p>
                        <ul className="list-disc pl-4">
                            {report.blocking_errors.map((error, index) => (
                                <li key={index}>{error}</li>
                            ))}
                        </ul>
                    </AlertDescription>
                </Alert>
            )}
            {report.warnings.length > 0 && (
                <Alert>
                    <AlertTitle>Internal review notes</AlertTitle>
                    <AlertDescription>
                        <ul className="list-disc pl-4">
                            {report.warnings.map((warning, index) => (
                                <li key={index}>{warning}</li>
                            ))}
                        </ul>
                    </AlertDescription>
                </Alert>
            )}
        </>
    );
}
