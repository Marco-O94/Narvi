import { Deferred, Head } from '@inertiajs/react';
import {
    CircleAlert,
    CircleArrowUp,
    CircleCheck,
    History as HistoryIcon,
    PowerOff,
    RefreshCw,
    ScrollText,
    TriangleAlert,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import UpdateController from '@/actions/App/Http/Controllers/Admin/UpdateController';
import { CheckboxField } from '@/components/checkbox-field';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { CopyField } from '@/components/copy-field';
import { DataList, DataRow } from '@/components/data-list';
import { Form } from '@/components/form';
import InputError from '@/components/input-error';
import { Page, PageHeader } from '@/components/page';
import { RelativeTime } from '@/components/relative-time';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { UpdateProgress } from '@/components/update-progress';
import { msg, t, tx } from '@/lib/t';
import { index, log } from '@/routes/admin/updates';

type Release = {
    version: string;
    date: string;
    security: boolean;
    notes: Record<string, string[]>;
};

type Run = {
    id: string;
    state: 'done' | 'failed' | 'refused' | 'broken';
    from: string;
    to: string;
    message: string;
};

type Stop = { name: string; message: string; fix: string | null };

type Changes = {
    total: number;
    /** What the server compares with the files, so that consent counts for what was shown. */
    consent: string;
    files: { path: string; kind: 'added' | 'changed' | 'deleted' }[];
};

type Preflight = {
    /** What nobody can agree to, by version. */
    stops: Record<string, Stop[]>;
    /** Why there would be no copy of the database, by version. */
    withoutCopy: Record<string, string>;
    changes: Changes | null;
};

type Level = 'off' | 'fixes' | 'all';

type Props = {
    installed: string;
    fromArchive: boolean;
    /** What NARVI_UPDATES allows. */
    mode: 'on' | 'notify' | 'off';
    root: string;
    releases: Release[];
    /** The versions that a button can install, the newest first. */
    choices: string[];
    checkedAt: string | null;
    checkError: string | null;
    /** No answer for a week. */
    isStale: boolean;
    hasScheduler: boolean;
    open: {
        state: 'waiting' | 'late' | 'running' | 'stuck';
        version: string;
        progress: string | null;
    } | null;
    steps: string[];
    outcome: (Run & { warnings: string[] }) | null;
    runs: (Run & { finishedAt: string })[];
    automatic: Level;
    /** The last choice made here was lost, because the password came first. */
    wasInterrupted: boolean;
    sendsMail: boolean;
    preflight?: Preflight;
};

const guide = 'https://github.com/Marco-O94/Narvi/blob/main/docs/updates.md';

export default function Updates(props: Props) {
    const { installed, fromArchive, mode, releases, open, outcome, runs } =
        props;
    const isUpdating = open?.state === 'waiting' || open?.state === 'running';

    return (
        <>
            <Head title={t('Updates')} />

            <Page>
                <PageHeader
                    title={t('Updates')}
                    description={t(
                        fromArchive
                            ? 'This site runs Narvi :version, installed from an archive.'
                            : 'This site runs Narvi :version, deployed with git.',
                        { version: installed },
                    )}
                    actions={
                        mode !== 'off' && (
                            <Form
                                {...UpdateController.check.form()}
                                options={{ preserveScroll: true }}
                            >
                                {({ processing }) => (
                                    <Button
                                        variant="outline"
                                        disabled={processing}
                                    >
                                        {t(
                                            processing
                                                ? 'Checking'
                                                : 'Check now',
                                        )}
                                    </Button>
                                )}
                            </Form>
                        )
                    }
                />

                {mode === 'off' ? (
                    <SectionCard
                        icon={PowerOff}
                        title={t('Updates are off')}
                        description={t(
                            'NARVI_UPDATES is off in .env, so this site does not look for new releases.',
                        )}
                    />
                ) : (
                    <div className="space-y-8">
                        {props.wasInterrupted && !isUpdating && (
                            <Notice
                                title={t('Nothing was started or saved yet')}
                            >
                                {t(
                                    'Your password was needed first. It is confirmed now: make your choice again.',
                                )}
                            </Notice>
                        )}
                        {/* The end of the last update is no news once the next one goes on. */}
                        {outcome && !isUpdating && (
                            <Outcome outcome={outcome} />
                        )}
                        <Current {...props} />
                        {releases.length > 0 && <News releases={releases} />}
                        {mode === 'on' && open?.state !== 'running' && (
                            <Automatic {...props} />
                        )}
                        {runs.length > 0 && <Runs runs={runs} />}
                    </div>
                )}
            </Page>
        </>
    );
}

/** The release that can be installed, or the update that runs. */
function Current(props: Props) {
    const {
        installed,
        fromArchive,
        mode,
        root,
        releases,
        choices,
        open,
        steps,
        hasScheduler,
        preflight,
    } = props;
    const isUpdating = open?.state === 'waiting' || open?.state === 'running';
    const [wasUpdating] = useState(isUpdating);

    if (isUpdating) {
        return (
            <UpdateProgress
                key={open.progress}
                // The button that asked for it is gone.
                takesFocus={!wasUpdating}
                version={open.version}
                file={open.progress}
                steps={steps}
            />
        );
    }

    if (releases.length === 0) {
        return (
            <SectionCard
                icon={props.checkedAt ? CircleCheck : RefreshCw}
                title={t(
                    props.checkedAt
                        ? 'You have the newest release'
                        : 'No release is known yet',
                )}
                description={<LastCheck {...props} />}
            >
                {mode === 'on' && !hasScheduler && <NoScheduler root={root} />}
            </SectionCard>
        );
    }

    const [newest] = releases;
    const [first, fix] = choices.map((version) =>
        releases.find((release) => release.version === version)!,
    );
    const isSecurity = releases.some(({ security }) => security);

    return (
        <SectionCard
            icon={CircleArrowUp}
            title={t('Narvi :version is available', {
                version: newest.version,
            })}
            description={<LastCheck {...props} />}
            action={
                isSecurity && (
                    <StatusBadge state="error">
                        {t('Fixes a security problem')}
                    </StatusBadge>
                )
            }
            footer={
                first && (
                    <>
                        {fix && (
                            <UpdateButton
                                {...props}
                                release={fix}
                                variant="outline"
                            />
                        )}
                        <UpdateButton {...props} release={first} />
                    </>
                )
            }
        >
            <div className="space-y-5">
                {open?.state === 'late' && (
                    <Notice
                        title={t('Narvi :version was not installed', {
                            version: open.version,
                        })}
                    >
                        {t(
                            'Nothing on the server answered the request for 15 minutes, so it does not count any more.',
                        )}
                    </Notice>
                )}
                {open?.state === 'stuck' && !props.outcome && (
                    <Notice
                        title={t('The update to Narvi :version did not end', {
                            version: open.version,
                        })}
                    >
                        {t(
                            'It needs a person on the server: run “php artisan narvi:update” there.',
                        )}
                    </Notice>
                )}

                {mode === 'on' ? (
                    <>
                        {newest !== first && (
                            <p className="max-w-prose text-sm/6">
                                {first
                                    ? t(
                                          'Narvi :version can only be installed after :other: install that one first.',
                                          {
                                              version: newest.version,
                                              other: first.version,
                                          },
                                      )
                                    : `${t('Narvi :version cannot be installed over :other.', { version: newest.version, other: installed })} `}
                                {!first && <Guide>{t('Update by hand')}</Guide>}
                            </p>
                        )}
                        {!hasScheduler && <NoScheduler root={root} />}
                        {first && (
                            <Deferred data="preflight" fallback={<Checking />}>
                                {preflight && (
                                    <Findings
                                        preflight={preflight}
                                        versions={choices}
                                        canStart={
                                            hasScheduler &&
                                            open?.state !== 'stuck'
                                        }
                                    />
                                )}
                            </Deferred>
                        )}
                        {fix && (
                            <p className="max-w-prose text-sm/6 text-muted-foreground">
                                {t(
                                    'Narvi :version only fixes the version that you have. Choose it if you do not want the new features yet.',
                                    { version: fix.version },
                                )}
                            </p>
                        )}
                    </>
                ) : (
                    <ByHand fromArchive={fromArchive} root={root} />
                )}
            </div>
        </SectionCard>
    );
}

function LastCheck({ checkedAt, checkError, isStale }: Props) {
    return (
        <>
            {checkedAt
                ? tx('Last checked :time.', {
                      time: <RelativeTime date={checkedAt} />,
                  })
                : t('The official source has not answered yet.')}{' '}
            {checkError && (
                <span className="text-danger">
                    {t('The last check failed: :error', {
                        error: checkError,
                    })}{' '}
                </span>
            )}
            {isStale && (
                <span className="text-danger">
                    {t('There was no good answer for more than a week.')}
                </span>
            )}
        </>
    );
}

function UpdateButton({
    release: { version },
    installed,
    hasScheduler,
    open,
    preflight,
    variant = 'default',
}: Props & { release: Release; variant?: 'default' | 'outline' }) {
    const [losesChanges, setLosesChanges] = useState(false);
    const [hasCopy, setHasCopy] = useState(false);
    const changes = preflight?.changes ?? null;
    const withoutCopy = preflight?.withoutCopy[version];
    const isOff =
        !hasScheduler ||
        open?.state === 'stuck' ||
        preflight?.stops[version]?.length !== 0;

    if (isOff) {
        return (
            <Button variant={variant} disabled>
                {t('Update to :version', { version })}
            </Button>
        );
    }

    return (
        <ConfirmDialog
            trigger={
                <Button variant={variant}>
                    {t('Update to :version', { version })}
                </Button>
            }
            title={t('Update to Narvi :version?', { version })}
            description={[
                t(
                    'The site shows a maintenance page, usually for less than a minute.',
                ),
                withoutCopy === undefined &&
                    t(
                        'If the update fails, the site goes back to Narvi :version by itself.',
                        { version: installed },
                    ),
            ]
                .filter(Boolean)
                .join(' ')}
            confirmLabel={t('Update')}
            tone="default"
            form={UpdateController.store.form()}
            data={{
                version,
                ...(changes && losesChanges && { changes: changes.consent }),
                ...(withoutCopy && { without_copy: hasCopy }),
            }}
            disabled={
                (changes !== null && !losesChanges) ||
                (withoutCopy !== undefined && !hasCopy)
            }
        >
            {changes && (
                <>
                    <CheckboxField
                        label={t(
                            'Go on without the changes to the files of Narvi',
                        )}
                        hint={t(
                            'The new release will not contain them (:count). A copy stays in storage/updates/runs. Customisations belong in modules and in blocks of the site.',
                            { count: changes.total },
                        )}
                        checked={losesChanges}
                        onChange={setLosesChanges}
                    />
                    <ChangedFiles changes={changes} />
                </>
            )}
            {withoutCopy !== undefined && (
                <CheckboxField
                    label={t('I have a backup of the database of my own')}
                    hint={withoutCopy}
                    checked={hasCopy}
                    onChange={setHasCopy}
                />
            )}
        </ConfirmDialog>
    );
}

/** What stops the update, with what to do, and what the dialog will ask. */
function Findings({
    preflight: { stops, withoutCopy, changes },
    versions,
    canStart,
}: {
    preflight: Preflight;
    versions: string[];
    /** Whether nothing besides these checks keeps the button off. */
    canStart: boolean;
}) {
    // The two releases are mostly stopped by the same thing.
    const all = versions.flatMap((version) => stops[version] ?? []);
    const found = all.filter(
        ({ message }, position) =>
            all.findIndex((stop) => stop.message === message) === position,
    );

    if (
        found.length === 0 &&
        !changes &&
        Object.keys(withoutCopy).length === 0
    ) {
        return (
            canStart && (
                <p className="flex items-center gap-2 text-sm/6 text-muted-foreground">
                    <CircleCheck
                        aria-hidden="true"
                        className="size-4 text-success"
                    />
                    {t('Nothing stops the update.')}
                </p>
            )
        );
    }

    return (
        <div className="space-y-5">
            {found.length > 0 && (
                <div className="space-y-2">
                    <h3 className="text-sm/6 font-medium">
                        {t('What stops the update')}
                    </h3>
                    <ul className="divide-y text-sm/6">
                        {found.map(({ name, message, fix }) => (
                            <li
                                key={name + message}
                                className="flex gap-3 py-3 first:pt-0 last:pb-0"
                            >
                                <CircleAlert
                                    aria-hidden="true"
                                    className="mt-1 size-4 shrink-0 text-danger"
                                />
                                <div className="min-w-0 wrap-anywhere">
                                    <p>{message}</p>
                                    {fix && (
                                        <p className="text-muted-foreground">
                                            {fix}
                                        </p>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                </div>
            )}
            {changes && (
                <div className="space-y-2">
                    <h3 className="text-sm/6 font-medium">
                        {t('Files of Narvi that were changed on this server')}
                    </h3>
                    <p className="max-w-prose text-sm/6 text-muted-foreground">
                        {t(
                            'The new release will not contain these changes. Before the update you are asked whether to go on.',
                        )}
                    </p>
                    <ChangedFiles changes={changes} />
                </div>
            )}
            {Object.keys(withoutCopy).length > 0 && (
                <Notice title={t('The database cannot be copied first')}>
                    {withoutCopy[versions[0]] ?? Object.values(withoutCopy)[0]}{' '}
                    {t(
                        'Before the update you are asked for a backup of your own.',
                    )}
                </Notice>
            )}
        </div>
    );
}

function ChangedFiles({ changes: { total, files } }: { changes: Changes }) {
    return (
        <div className="space-y-2">
            <ul
                // It scrolls, so the keyboard has to reach it.
                tabIndex={0}
                aria-label={t('Changed files')}
                className="max-h-48 divide-y overflow-y-auto rounded-md bg-muted text-sm/5 outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
            >
                {files.map(({ path, kind }) => (
                    <li
                        key={path}
                        className="flex items-baseline justify-between gap-3 px-3 py-2"
                    >
                        <span className="min-w-0 font-mono text-[0.8125rem] wrap-anywhere">
                            {path}
                        </span>
                        <span className="shrink-0 text-muted-foreground">
                            {t(kind, {}, 'file')}
                        </span>
                    </li>
                ))}
            </ul>
            {total > files.length && (
                <p className="text-sm/6 text-muted-foreground">
                    {t(
                        'The first :shown of :total. All of them: php artisan narvi:update --dry-run -v',
                        { shown: files.length, total },
                    )}
                </p>
            )}
        </div>
    );
}

function Checking() {
    return (
        <div role="status" className="space-y-2">
            <span className="sr-only">
                {t('Checking whether this site can be updated')}
            </span>
            <Skeleton className="h-5 w-2/3" />
            <Skeleton className="h-5 w-1/2" />
        </div>
    );
}

function NoScheduler({ root }: { root: string }) {
    return (
        <div className="space-y-4">
            <Notice title={t('The scheduler does not run')}>
                {t(
                    'Without it, updates do not install from this page or by themselves. Add this line to cron, as the user that runs PHP for the web server. If PHP is elsewhere, use the path that “command -v php” prints.',
                )}
            </Notice>
            <CopyField
                kind="code"
                label={t('Line for cron')}
                value={`* * * * * cd ${root} && /usr/bin/php artisan schedule:run > /dev/null 2>&1`}
            />
            <CopyField
                label={t('Until then, update in a terminal')}
                value="php artisan narvi:update"
            />
        </div>
    );
}

function ByHand({ fromArchive, root }: { fromArchive: boolean; root: string }) {
    if (!fromArchive) {
        return (
            <p className="max-w-prose text-sm/6">
                {t(
                    'This site is deployed with git, so git also updates it. Checking out the new version is not enough: the packages, the assets and the database have to follow, while the site is down.',
                )}{' '}
                <Guide section="a-site-deployed-with-git">
                    {t('All the commands, in order')}
                </Guide>
            </p>
        );
    }

    return (
        <div className="space-y-4">
            <p className="max-w-prose text-sm/6">
                {t(
                    'NARVI_UPDATES in .env leaves the update to the command line.',
                )}{' '}
                <Guide>{t('Read how')}</Guide>
            </p>
            <CopyField
                kind="code"
                label={t('Run this in :folder', { folder: root })}
                value="php artisan narvi:update"
            />
        </div>
    );
}

/** Those that ask for something come first. */
const urgent = ['Security', 'Upgrade notes'];

function News({ releases }: { releases: Release[] }) {
    return (
        <SectionCard icon={ScrollText} title={t('What is new')} flush>
            <div className="divide-y">
                {releases.map(({ version, date, notes }) => (
                    <article
                        key={version}
                        className="grid gap-x-8 gap-y-3 p-5 md:px-6 lg:grid-cols-[10rem_1fr]"
                    >
                        <div className="space-y-1">
                            <h3 className="text-sm/6 font-semibold">
                                Narvi {version}
                            </h3>
                            <p className="text-sm/6 text-muted-foreground">
                                {date}
                            </p>
                        </div>
                        <div className="min-w-0 space-y-4 text-sm/6">
                            {[
                                ...urgent.filter((name) => notes[name]),
                                ...Object.keys(notes).filter(
                                    (name) => !urgent.includes(name),
                                ),
                            ].map((name) => (
                                <div key={name}>
                                    <h4 className="font-medium">
                                        {t(name, {}, 'changelog')}
                                    </h4>
                                    <ul className="max-w-prose list-disc space-y-1 pl-5 wrap-anywhere text-muted-foreground">
                                        {notes[name].map((note) => (
                                            <li key={note}>{note}</li>
                                        ))}
                                    </ul>
                                </div>
                            ))}
                        </div>
                    </article>
                ))}
            </div>
        </SectionCard>
    );
}

function Automatic({ installed, automatic, sendsMail }: Props) {
    const [major, minor, patch] = installed
        .split('.')
        .map((part) => parseInt(part, 10));
    const levels: { value: Level; title: string; text: string }[] = [
        {
            value: 'off',
            title: t('None', {}, 'releases'),
            text: t(
                'You install each release here. When one fixes a security problem, the administrators get a mail.',
            ),
        },
        {
            value: 'fixes',
            title: t('Only fixes'),
            text: t(
                'The fixes of the version you have, such as :fix. Once :next is out, :current gets no more fixes, not even for security problems: one mail tells you, and you update here.',
                {
                    fix: `${major}.${minor}.${patch + 1}`,
                    next: `${major}.${minor + 1}`,
                    current: `${major}.${minor}`,
                },
            ),
        },
        {
            value: 'all',
            title: t('Every release'),
            text: t(
                'Also new features, such as :next. A new first number, such as :major, always waits for you.',
                { next: `${major}.${minor + 1}`, major: `${major + 1}.0` },
            ),
        },
    ];

    return (
        <Form
            {...UpdateController.automatic.form()}
            options={{ preserveScroll: true }}
        >
            {({ processing, errors }) => (
                <SectionCard
                    icon={RefreshCw}
                    title={t('Automatic updates')}
                    description={t(
                        'The site installs new releases by itself between 03:00 and 04:00 UTC, and the administrators get a mail with the result. It installs nothing that needs your consent.',
                    )}
                    footer={
                        <Button variant="outline" disabled={processing}>
                            {t('Save automatic updates')}
                        </Button>
                    }
                >
                    <fieldset className="space-y-4">
                        <legend className="sr-only">
                            {t('Releases that the site installs by itself')}
                        </legend>
                        {levels.map(({ value, title, text }) => (
                            <label
                                key={value}
                                className="flex cursor-pointer items-start gap-3 rounded-sm has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50"
                            >
                                <input
                                    type="radio"
                                    name="level"
                                    value={value}
                                    defaultChecked={value === automatic}
                                    className="mt-0.5 size-4 shrink-0 accent-foreground outline-none"
                                />
                                <span className="text-sm/5">
                                    <span className="block font-medium">
                                        {title}
                                    </span>
                                    <span className="block max-w-prose text-muted-foreground">
                                        {text}
                                    </span>
                                </span>
                            </label>
                        ))}
                        <InputError message={errors.level} />
                    </fieldset>
                    {!sendsMail && (
                        <div className="mt-4">
                            <Notice title={t('Nobody gets these mails')}>
                                {t(
                                    'MAIL_MAILER in .env writes them to a log. Set a mail server to receive them.',
                                )}
                            </Notice>
                        </div>
                    )}
                </SectionCard>
            )}
        </Form>
    );
}

const states = {
    done: { label: msg('Installed'), state: 'done' },
    failed: { label: msg('Failed'), state: 'error' },
    refused: { label: msg('Not started', 'update'), state: 'off' },
    broken: { label: msg('Not finished'), state: 'error' },
} as const;

function Runs({ runs }: { runs: Props['runs'] }) {
    return (
        <SectionCard icon={HistoryIcon} title={t('Last updates')} flush>
            <DataList>
                {runs.map(({ id, state, from, to, message, finishedAt }) => (
                    <DataRow
                        key={id}
                        title={
                            <span className="flex items-center gap-2">
                                <span className="truncate">
                                    {t(
                                        ':from to :to',
                                        { from, to },
                                        'versions',
                                    )}
                                </span>
                                <StatusBadge state={states[state].state}>
                                    {t(states[state].label, {}, 'update')}
                                </StatusBadge>
                            </span>
                        }
                        meta={
                            <span className="block wrap-anywhere whitespace-normal">
                                <RelativeTime date={finishedAt} />
                                {state !== 'done' && `. ${message}`}
                            </span>
                        }
                        actions={
                            <Button size="sm" variant="outline" asChild>
                                <a
                                    href={log.url(id)}
                                    target="_blank"
                                    rel="noopener"
                                >
                                    {tx(
                                        'Log<sr> of the update from :from to :to (new tab)</sr>',
                                        {
                                            sr: (words) => (
                                                <span className="sr-only">
                                                    {words}
                                                </span>
                                            ),
                                            from,
                                            to,
                                        },
                                    )}
                                </a>
                            </Button>
                        }
                    />
                ))}
            </DataList>
        </SectionCard>
    );
}

function Outcome({ outcome }: { outcome: NonNullable<Props['outcome']> }) {
    const { state, from, to, message, warnings } = outcome;

    if (state === 'done') {
        return (
            <Alert variant={warnings.length > 0 ? 'warning' : 'default'}>
                <CircleCheck aria-hidden="true" />
                <AlertTitle>
                    {t('Narvi :version is installed', { version: to })}
                </AlertTitle>
                {warnings.length > 0 && (
                    <AlertDescription className="wrap-anywhere">
                        {warnings.map((warning) => (
                            <p key={warning}>{warning}</p>
                        ))}
                    </AlertDescription>
                )}
            </Alert>
        );
    }

    return (
        <Alert variant="destructive">
            <CircleAlert aria-hidden="true" />
            <AlertTitle>
                {
                    {
                        failed: t(
                            'The update to Narvi :version failed, and the site runs on :other',
                            { version: to, other: from },
                        ),
                        refused: t(
                            'Narvi :version was not installed, and nothing was changed',
                            { version: to },
                        ),
                        broken: t(
                            'The update to Narvi :version needs a person on the server',
                            { version: to },
                        ),
                    }[state]
                }
            </AlertTitle>
            <AlertDescription className="wrap-anywhere">
                {[message, ...warnings].map((line) => (
                    <p key={line}>{line}</p>
                ))}
            </AlertDescription>
        </Alert>
    );
}

function Notice({ title, children }: { title: string; children: ReactNode }) {
    return (
        <Alert variant="warning">
            <TriangleAlert aria-hidden="true" />
            <AlertTitle>{title}</AlertTitle>
            <AlertDescription className="wrap-anywhere">
                <p>{children}</p>
            </AlertDescription>
        </Alert>
    );
}

function Guide({ section, children }: { section?: string; children: string }) {
    return (
        <a
            href={section ? `${guide}#${section}` : guide}
            target="_blank"
            rel="noopener noreferrer"
            className="underline decoration-muted-foreground/60 underline-offset-4 transition-colors hover:decoration-current"
        >
            {children}
            <span className="sr-only"> {t('(new tab)')}</span>
        </a>
    );
}

Updates.layout = () => ({
    breadcrumbs: [{ title: t('Updates'), href: index() }],
});
