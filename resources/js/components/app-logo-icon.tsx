import { cn } from '@/lib/utils';

/** The Narvi emblem, in the variant that suits the current theme. */
export default function AppLogoIcon({ className }: { className?: string }) {
    return (
        <>
            <img
                src="/images/mark-on-light.png"
                alt=""
                className={cn('object-contain dark:hidden', className)}
            />
            <img
                src="/images/mark-on-dark.png"
                alt=""
                className={cn('hidden object-contain dark:block', className)}
            />
        </>
    );
}
