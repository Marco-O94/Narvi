import { router } from '@inertiajs/react';
import { CircleArrowUp } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { SectionCard } from '@/components/section-card';
import { Spinner } from '@/components/ui/spinner';

type Progress = {
    step: number;
    steps: number;
    state: 'running' | 'done' | 'failed';
};

/** By the names of App\Updates\Updater::STEPS. */
const labels: Record<string, string> = {
    preflight: 'Checking the site',
    download: 'Downloading',
    verify: 'Checking the archive',
    stage: 'Unpacking the files',
    maintenance: 'Showing the maintenance page',
    copy: 'Copying the database',
    prepare: 'Updating the database and checking the pages',
    caches: 'Preparing the caches',
    switch: 'Switching to the new version',
    probe: 'Trying the site',
    finish: 'Finishing',
};

/** A file of the web server, which answers also while the site does not. Null until the update starts. */
const read = async (file: string): Promise<Progress | null> => {
    try {
        const response = await fetch(`/${file}`, { cache: 'no-store' });

        return response.ok ? ((await response.json()) as Progress) : null;
    } catch {
        return null;
    }
};

/** Whether the panel can be shown again. */
const isUp = async () => {
    try {
        const { status } = await fetch(window.location.pathname, {
            cache: 'no-store',
        });

        return status !== 503;
    } catch {
        return false;
    }
};

const seconds = 2;

/** Follows an update that was asked for or that runs, and loads the screen again at its end. */
export function UpdateProgress({
    version,
    file,
    steps,
    takesFocus = false,
    onEnd = () => window.location.reload(),
}: {
    version: string;
    /** In public/. Null for an update that nobody asked for in the panel. */
    file: string | null;
    steps: string[];
    /** When it takes the place of what the person just used. */
    takesFocus?: boolean;
    onEnd?: () => void;
}) {
    const [progress, setProgress] = useState<Progress | null>(null);
    const [isDown, setIsDown] = useState(false);
    const card = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (takesFocus) {
            card.current?.focus();
        }
    }, [takesFocus]);

    useEffect(() => {
        if (file === null) {
            return;
        }

        let timer: ReturnType<typeof setTimeout> | undefined;
        let stopped = false;
        let looks = 0;

        const look = async () => {
            const next = await read(file);

            if (stopped) {
                return;
            }

            looks++;

            if (next) {
                setProgress(next);
            } else if (looks % 15 === 0) {
                // The scheduler may have forgotten a request that it found too late.
                router.reload();
            }

            if (next && next.state !== 'running') {
                if (await isUp()) {
                    onEnd();

                    return;
                }

                setIsDown(true);
            }

            if (!stopped) {
                timer = setTimeout(() => void look(), seconds * 1000);
            }
        };

        void look();

        return () => {
            stopped = true;
            clearTimeout(timer);
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps -- a new function each time, and only the last look calls it
    }, [file]);

    const step = progress ? steps[progress.step - 1] : undefined;
    const text = () => {
        if (file === null) {
            return 'It was started from the command line or by the site itself. Reload the page to see how it ended.';
        }

        if (isDown) {
            return progress?.state === 'done'
                ? 'The new version is installed, and the site is still in maintenance mode.'
                : 'The update stopped, and the site is still in maintenance mode. Somebody has to look on the server: run “php artisan narvi:update” there. The log is in storage/updates/runs.';
        }

        return progress
            ? `Step ${progress.step} of ${progress.steps}: ${(step && labels[step]) ?? step ?? 'Working'}.`
            : 'It starts within a minute.';
    };

    return (
        <div
            ref={card}
            tabIndex={-1}
            className="rounded-lg outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
        >
            <SectionCard
                icon={CircleArrowUp}
                title={`Updating to Narvi ${version}`}
                description="You can close this page. The update goes on, and the result is here afterwards."
            >
                <div className="space-y-3">
                    <div className="flex items-start gap-3 text-sm/6">
                        {!isDown && (
                            <Spinner
                                role="presentation"
                                aria-label={undefined}
                                className="mt-1 shrink-0 motion-reduce:animate-none"
                            />
                        )}
                        <p role="status">{text()}</p>
                    </div>
                    {progress && (
                        <div
                            role="progressbar"
                            aria-label="Update"
                            aria-valuemin={0}
                            aria-valuemax={progress.steps}
                            aria-valuenow={progress.step}
                            className="h-1 overflow-hidden rounded-full bg-muted"
                        >
                            <div
                                className="h-full rounded-full bg-primary transition-[width] motion-reduce:transition-none"
                                style={{
                                    width: `${(progress.step / progress.steps) * 100}%`,
                                }}
                            />
                        </div>
                    )}
                </div>
            </SectionCard>
        </div>
    );
}
