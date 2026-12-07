import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';

export function PageContainer({ className, ...props }: ComponentProps<'div'>) {
    return (
        <div
            data-slot="page-container"
            className={cn(
                'mx-auto flex w-full max-w-screen-2xl min-w-0 flex-col gap-6 p-4 sm:p-6 print:max-w-none print:p-0',
                className,
            )}
            {...props}
        />
    );
}
