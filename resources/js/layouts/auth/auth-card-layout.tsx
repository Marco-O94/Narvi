import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

export default function AuthCardLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <main className="flex min-h-svh items-center justify-center bg-muted p-4 dark:bg-background">
            <div className="w-full max-w-[400px] rounded-lg border bg-card p-6 text-card-foreground shadow-raised sm:p-8">
                {/* Not <Link>: only a full load changes <html lang> to the language of the site. */}
                <a
                    href={home.url()}
                    className="mx-auto mb-5 block w-fit rounded-md outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                >
                    <img
                        src="/images/mark-on-light.png"
                        alt="Narvi"
                        className="size-14 object-contain dark:hidden"
                    />
                    <img
                        src="/images/mark-on-dark.png"
                        alt="Narvi"
                        className="hidden size-14 object-contain dark:block"
                    />
                </a>

                <div className="mb-8 space-y-1 text-center">
                    <h1 className="text-2xl/8 font-semibold tracking-tight">
                        {title}
                    </h1>
                    {description && (
                        <p className="text-sm/6 text-pretty text-muted-foreground">
                            {description}
                        </p>
                    )}
                </div>

                {children}
            </div>
        </main>
    );
}
