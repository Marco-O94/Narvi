import { Link, router, usePage } from '@inertiajs/react';
import { FileCode2, History, Moon, Sun } from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import BlockController from '@/actions/App/Http/Controllers/Admin/BlockController';
import type { Example, PreviewReport } from '@/blocks/preview-runtime';
import type { BlockNode } from '@/blocks/render';
import { CodePreview } from '@/components/blocks/code-preview';
import { DeviceSwitch, usePreviewWidth } from '@/components/blocks/preview';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { RelativeTime } from '@/components/relative-time';
import { SectionCard } from '@/components/section-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { useAppearance } from '@/hooks/use-appearance';
import { changedParts, lineDiff } from '@/lib/line-diff';
import type { DiffLine } from '@/lib/line-diff';
import { t, tn, tx } from '@/lib/t';
import { cn } from '@/lib/utils';
import { unlock } from '@/routes/admin/blocks';

const names = ['index.tsx', 'block.json', 'fixtures.json'] as const;

type Files = Record<(typeof names)[number], string>;

/** What the checks found: in English, because it is for who wrote the block. */
export type Violation = {
    file: string;
    /** The line and the column in the source, or a JSON Pointer. */
    path: string;
    rule: string;
    message: string;
};

/** A block with code that came in at runtime, for an administrator. */
export type Code = {
    files: Files;
    /** What was approved before it, to compare with. */
    before: Files | null;
    examples: { name: string; tree: BlockNode | null }[];
    /** The CSS of the theme of the site. */
    theme: string;
    /** What visitors have while they do not get it, for the first example. */
    fallback: BlockNode | null;
    /** Why visitors do not get it although it is approved: the switch of the site, or a file that the server could not write. */
    stopped: 'switch' | 'file' | null;
    versions: {
        id: number;
        isCurrent: boolean;
        user: string | null;
        at: string;
    }[];
};

/** How far the checks are. "found" is what the server keeps, and decides whether the block can be approved. */
export type Checks = {
    built: string | undefined;
    /** Why they could not run here, in a sentence. That says nothing of the block. */
    problem: string | undefined;
    /** The server has what this run found. Until then "found" is that of an earlier one. */
    isOver: boolean;
    onReport: (failures: PreviewReport['failures']) => void;
    onProblem: (error: unknown) => void;
};

const couldNotRun = (reason: unknown) =>
    t(
        'The checks could not run in this browser: :reason. Reload the page, or try another browser.',
        { reason: String(reason).replace(/\.$/, '') },
    );

/** What the rules refuse in the source. They parse it, and never run it. */
async function refusedIn(files: Files): Promise<Violation[]> {
    const { checkSource } = await import('@/blocks/source-rules.mjs');

    return checkSource(files['index.tsx'], JSON.parse(files['block.json'])).map(
        ({
            path,
            rule,
            message,
        }: Pick<Violation, 'path' | 'rule' | 'message'>) => ({
            file: 'index.tsx',
            path,
            rule,
            message,
        }),
    );
}

/** How long the frame may take to start, and then the examples, in milliseconds. */
const patience = 30_000;

/** How long the frame has to be quiet, in milliseconds: an example can also fail right after it is drawn. */
const settled = 1000;

/** The server refuses more. */
const limits = { violations: 100, path: 500, message: 2000 };

const keyOf = (violations: Violation[] | null) =>
    JSON.stringify(
        violations?.map(({ file, path, rule, message }) => [
            file,
            path,
            rule,
            message,
        ]),
    );

/** What the build says about a source that it cannot read. Undefined for any other error, such as an engine that did not load. */
function buildErrors(error: unknown): Violation[] | undefined {
    const errors = (
        error as {
            errors?: {
                text: string;
                location: { line: number; column: number } | null;
            }[];
        } | null
    )?.errors;

    return Array.isArray(errors)
        ? errors.map(({ text, location }) => ({
              file: 'index.tsx',
              path: location ? `${location.line}:${location.column + 1}` : '',
              rule: 'build',
              message: text,
          }))
        : undefined;
}

/**
 * Check a block with code in this browser: its source, its build, and that each example renders in the frame that CodePreview draws with what
 * this gives. The result goes to the server, for the approval and for who wrote the block. Nothing of the block runs outside that frame.
 */
export function useCodeChecks({
    type,
    hash,
    found,
    code,
}: {
    type: { namespace: string; name: string };
    hash: string;
    /** What the server has for this content. Null until the checks ran once. */
    found: Violation[] | null;
    /** Null for who cannot approve it. */
    code: Code | null;
}): Checks {
    const [built, setBuilt] = useState<string>();
    const [problem, setProblem] = useState<string>();
    const [isOver, setIsOver] = useState(false);
    const patient = useRef<ReturnType<typeof setTimeout>>(undefined);
    const latest = useRef({ type, found, code });
    const stored = useRef<string>(undefined);

    useEffect(() => {
        latest.current = { type, found, code };
    });

    const report = useCallback(
        (violations: Violation[]) => {
            const all = violations
                .slice(0, limits.violations)
                .map((violation) => ({
                    ...violation,
                    path: violation.path.slice(0, limits.path),
                    message: violation.message.slice(0, limits.message),
                }));
            const key = keyOf(all);

            if (key === stored.current) {
                return;
            }

            if (
                stored.current === undefined &&
                key === keyOf(latest.current.found)
            ) {
                setIsOver(true);

                return;
            }

            const failed = (message: string) => {
                stored.current = undefined;
                setProblem(message);
            };
            const notSaved = () => {
                failed(
                    t(
                        'The result of the checks could not be saved, so the block cannot be approved yet. Reload the page to try again.',
                    ),
                );

                return false;
            };

            stored.current = key;
            setIsOver(false);
            router.put(
                BlockController.check.url({ ...latest.current.type, hash }),
                { violations: all },
                {
                    async: true,
                    only: ['block'],
                    preserveScroll: true,
                    preserveState: true,
                    showProgress: false,
                    onSuccess: () => {
                        setProblem(undefined);
                        setIsOver(true);
                    },
                    onError: (errors) => failed(Object.values(errors)[0]),
                    onHttpException: notSaved,
                    onNetworkError: notSaved,
                },
            );
        },
        [hash],
    );

    const onReport = useCallback(
        (failures: PreviewReport['failures']) => {
            clearTimeout(patient.current);

            if (failures === null) {
                setProblem(undefined);
                patient.current = setTimeout(
                    () =>
                        report([
                            {
                                file: 'index.tsx',
                                path: '',
                                rule: 'render',
                                message: `The examples did not finish in ${patience / 1000} seconds: the block may loop without end.`,
                            },
                        ]),
                    patience,
                );

                return;
            }

            const examples = latest.current.code?.examples ?? [];
            const all = [
                ...examples.map(({ name, tree }) => ({
                    example: name as string | null,
                    message:
                        tree === null
                            ? 'A block that this example uses is missing or has changed, or the examples are too large together.'
                            : '',
                })),
                ...failures,
            ].filter(({ message }) => message !== '');
            const violations = all.map(({ example, message }) => ({
                file: example === null ? 'index.tsx' : 'fixtures.json',
                path:
                    example === null
                        ? ''
                        : `/${examples.findIndex(({ name }) => name === example)}`,
                rule: 'render',
                message:
                    example === null
                        ? `The block does not start: ${message}`
                        : `The example "${example}" does not render: ${message}`,
            }));

            // React may try an example more than once.
            const once = new Map(
                violations.map((violation) => [keyOf([violation]), violation]),
            );
            patient.current = setTimeout(
                () => report([...once.values()]),
                settled,
            );
        },
        [report],
    );

    const onProblem = useCallback((error: unknown) => {
        clearTimeout(patient.current);
        setProblem(couldNotRun(error));
    }, []);

    useEffect(() => {
        const files = latest.current.code?.files;

        if (!files) {
            return;
        }

        let isHere = true;
        stored.current = undefined;
        setBuilt(undefined);
        setProblem(undefined);
        setIsOver(false);

        const check = async () => {
            const refused = await refusedIn(files);

            if (refused.length > 0) {
                return refused;
            }

            const { buildSource } = await import('@/blocks/build-source');
            const file = await buildSource(files['index.tsx']);

            if (isHere) {
                setBuilt(file);
                // The frame answers with onReport() when it starts. Until then nothing of the block ran, so it is not its fault.
                patient.current = setTimeout(
                    () =>
                        setProblem(couldNotRun(t('the preview did not start'))),
                    patience,
                );
            }

            return [];
        };

        check()
            .catch((error: unknown) => {
                const errors = buildErrors(error);

                if (!errors) {
                    throw error;
                }

                return errors;
            })
            .then(
                (violations) =>
                    isHere && violations.length > 0 && report(violations),
                (error: unknown) => isHere && onProblem(error),
            );

        return () => {
            isHere = false;
            clearTimeout(patient.current);
        };
    }, [hash, report, onProblem]);

    return { built, problem, isOver, onReport, onProblem };
}

/** How the checks went, in the card with the answer. */
export function ChecksResult({
    checks: { problem, isOver },
    found,
    isApproved,
}: {
    checks: Checks;
    found: Violation[] | null;
    isApproved: boolean;
}) {
    const isNow = isOver && !problem;
    const hasFailed = !!found?.length;

    return (
        <div role="status" className="space-y-2 text-sm/6">
            <p
                className={cn(
                    (problem || (isNow && hasFailed)) && 'text-danger',
                )}
            >
                {problem ??
                    (!isOver
                        ? t('The checks are running…')
                        : !hasFailed
                          ? t(
                                'The checks passed: the rules on the source, the build and each example.',
                            )
                          : isApproved
                            ? t(
                                  'The checks did not pass, and the block is approved: visitors may have it now. Refuse it, or have it corrected and sent again. An agent reads what they found with get_block.',
                              )
                            : t(
                                  'The checks did not pass, so the block cannot be approved. An agent reads what they found with get_block.',
                              ))}
            </p>
            {hasFailed && !isNow && (
                <p className="text-muted-foreground">
                    {t('What they found the last time:')}
                </p>
            )}
            {hasFailed && <ViolationList violations={found} />}
        </div>
    );
}

const ViolationList = ({ violations }: { violations: Violation[] }) => (
    <ul className="max-h-80 list-disc space-y-1 overflow-auto pl-5 wrap-anywhere">
        {violations.map((violation) => (
            <li key={keyOf([violation])}>
                <span className="font-mono text-[0.8125rem]/6">
                    {violation.file} {violation.path}
                </span>{' '}
                {violation.message}
            </li>
        ))}
    </ul>
);

/** The examples of the block, one under the other, in the frame where its code runs. */
export function CodeExamples({
    type,
    code,
    checks: { built, onReport, onProblem },
}: {
    type: string;
    code: Code;
    checks: Checks;
}) {
    const [width, setWidth] = usePreviewWidth();
    const { resolvedAppearance } = useAppearance();
    const [mode, setMode] = useState<string>(resolvedAppearance);
    const examples = useMemo(
        () => code.examples.filter((one): one is Example => one.tree !== null),
        [code.examples],
    );

    return (
        <section
            aria-label={t('Preview')}
            className="overflow-hidden rounded-lg border bg-card shadow-card"
        >
            <div className="flex flex-wrap items-center justify-between gap-3 border-b px-4 py-3">
                <h2 className="text-sm/6 font-medium">{t('Preview')}</h2>
                <div className="flex gap-3">
                    <ToggleGroup
                        type="single"
                        variant="outline"
                        size="sm"
                        aria-label={t('Colours of the preview')}
                        value={mode}
                        // Pressing the current one again gives nothing.
                        onValueChange={(value) => value && setMode(value)}
                    >
                        <ToggleGroupItem
                            value="light"
                            aria-label={t('Light')}
                            title={t('Light')}
                        >
                            <Sun />
                        </ToggleGroupItem>
                        <ToggleGroupItem
                            value="dark"
                            aria-label={t('Dark')}
                            title={t('Dark')}
                        >
                            <Moon />
                        </ToggleGroupItem>
                    </ToggleGroup>
                    <DeviceSwitch width={width} onChange={setWidth} />
                </div>
            </div>
            <div
                // It scrolls, and not every example holds something that takes the focus.
                tabIndex={0}
                role="group"
                aria-label={t('Preview')}
                className="max-h-[70svh] overflow-auto bg-muted p-4 outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:ring-inset md:p-8"
            >
                <p className="mb-4 max-w-prose text-sm/6 text-muted-foreground">
                    {t(
                        'Images and the fonts of the site are not loaded here: an image is an empty frame, and the texts have a font of your computer.',
                    )}
                </p>
                {built === undefined ? (
                    <p className="max-w-prose text-sm/6 text-muted-foreground">
                        {t(
                            'The preview appears once the rules on the source and the build have passed.',
                        )}
                    </p>
                ) : (
                    <div className="mx-auto w-fit">
                        <CodePreview
                            type={type}
                            built={built}
                            examples={examples}
                            theme={code.theme}
                            isDark={mode === 'dark'}
                            width={width}
                            onReport={onReport}
                            onProblem={onProblem}
                        />
                    </div>
                )}
            </div>
        </section>
    );
}

const signs = { same: ' ', added: '+', removed: '-' };

/** The three files of the block, with what changed since the version that was approved before. */
export function CodeSource({ files, before }: Pick<Code, 'files' | 'before'>) {
    return (
        <SectionCard
            icon={FileCode2}
            title={t('Source')}
            description={
                before
                    ? t(
                          'With what changed since the version that was approved before: − is what went, + is what came.',
                      )
                    : t('What runs in the browser of your visitors.')
            }
        >
            <div className="space-y-5">
                {names.map((name) => (
                    <SourceFile
                        key={name}
                        name={name}
                        before={before?.[name]}
                        after={files[name]}
                    />
                ))}
            </div>
        </SectionCard>
    );
}

/** A file to read, or what changed in it, where the lines far from a change are folded. */
function SourceFile({
    name,
    before,
    after,
}: {
    name: string;
    before: string | undefined;
    after: string;
}) {
    const lines = useMemo(
        () =>
            before === undefined || before === after
                ? null
                : lineDiff(before, after),
        [before, after],
    );
    const count = (change: DiffLine['change']) =>
        lines!.filter((line) => line.change === change).length;

    return (
        <div className="space-y-1.5">
            <h3 className="font-mono text-[0.8125rem]/6 font-medium">
                {name}
                {before !== undefined && (
                    <span className="font-sans font-normal text-muted-foreground">
                        {' '}
                        {lines
                            ? [
                                  tn(
                                      ':count line added|:count lines added',
                                      count('added'),
                                  ),
                                  tn(
                                      ':count line removed|:count lines removed',
                                      count('removed'),
                                  ),
                              ].join(', ')
                            : t('has not changed')}
                    </span>
                )}
            </h3>
            <div
                // It scrolls, and may hold nothing that takes the focus.
                tabIndex={0}
                role="group"
                aria-label={name}
                className="max-h-128 overflow-auto rounded-md bg-muted p-3 font-mono text-[0.8125rem]/5 whitespace-pre outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
            >
                {lines
                    ? changedParts(lines).map(({ isFar, lines }, index) =>
                          isFar ? (
                              // Two texts to read: their lines never move.
                              // eslint-disable-next-line react/no-array-index-key
                              <details key={index}>
                                  <summary className="cursor-pointer font-sans text-muted-foreground">
                                      {tn(
                                          ':count line that has not changed|:count lines that have not changed',
                                          lines.length,
                                      )}
                                  </summary>
                                  <Lines lines={lines} />
                              </details>
                          ) : (
                              // eslint-disable-next-line react/no-array-index-key
                              <Lines key={index} lines={lines} />
                          ),
                      )
                    : after}
            </div>
        </div>
    );
}

const Lines = ({ lines }: { lines: DiffLine[] }) =>
    lines.map(({ change, text }, index) => (
        <span
            // eslint-disable-next-line react/no-array-index-key
            key={index}
            className={cn(
                'block w-max min-w-full',
                change === 'added' && 'bg-success-soft text-success',
                change === 'removed' && 'bg-danger-soft text-danger',
            )}
        >
            {signs[change]} {text}
        </span>
    ));

/** The versions that were approved, to go back to one. */
export function Versions({
    type,
    files,
    versions,
    isLocked,
}: {
    type: { namespace: string; name: string };
    /** Those there are now. */
    files: Files;
    versions: Code['versions'];
    /** Whether the password was not typed for a while. */
    isLocked: boolean;
}) {
    const { unlocked } = usePage().flash;
    const [open, setOpen] = useState<unknown>(unlocked);

    return (
        <SectionCard
            icon={History}
            title={t('Approved versions')}
            description={t('The last 10, the newest approval first.')}
        >
            <ul className="divide-y">
                {versions.map(({ id, isCurrent, user, at }) => (
                    <li
                        key={id}
                        className="flex flex-wrap items-center justify-between gap-3 py-3 text-sm/6 first:pt-0 last:pb-0"
                    >
                        <span>
                            {tx(
                                user
                                    ? 'Approved :when by :user'
                                    : 'Approved :when by a deleted account',
                                { when: <RelativeTime date={at} />, user },
                            )}
                        </span>
                        {isCurrent ? (
                            <Badge>{t('In use')}</Badge>
                        ) : isLocked ? (
                            <Button size="sm" variant="outline" asChild>
                                <Link
                                    href={unlock(type, {
                                        query: { version: id },
                                    })}
                                >
                                    {t('Go back to it')}
                                </Link>
                            </Button>
                        ) : (
                            <GoBack
                                type={type}
                                id={id}
                                files={files}
                                open={open === `version ${id}`}
                                onOpenChange={(open) =>
                                    setOpen(open ? `version ${id}` : null)
                                }
                            />
                        )}
                    </li>
                ))}
            </ul>
        </SectionCard>
    );
}

/** Shows what would change, and asks the rules on the source of today again: the server may not be able to. */
function GoBack({
    type,
    id,
    files,
    open,
    onOpenChange,
}: {
    type: { namespace: string; name: string };
    id: number;
    files: Files;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const { version } = usePage<{
        version?: { id: number; files: Files } | null;
    }>().props;
    const there = version?.id === id ? version.files : undefined;
    const [found, setFound] = useState<Violation[]>();
    const [problem, setProblem] = useState<string>();

    useEffect(() => {
        if (!open) {
            return;
        }

        const failed = () => {
            setProblem(
                t(
                    'This version could not be loaded. Close this, and open it again.',
                ),
            );

            return false;
        };
        setProblem(undefined);
        router.reload({
            only: ['version'],
            data: { version: id },
            preserveUrl: true,
            showProgress: false,
            onHttpException: failed,
            onNetworkError: failed,
        });
    }, [open, id]);

    useEffect(() => {
        if (!open || !there) {
            return;
        }

        let isHere = true;
        refusedIn(there).then(
            (found) => isHere && setFound(found),
            (error: unknown) => isHere && setProblem(couldNotRun(error)),
        );

        return () => {
            isHere = false;
        };
    }, [open, there]);

    return (
        <ConfirmDialog
            open={open}
            onOpenChange={onOpenChange}
            trigger={
                <Button size="sm" variant="outline">
                    {t('Go back to it')}
                </Button>
            }
            title={t('Go back to this version?')}
            description={t(
                'It takes the place of the block there is now, and visitors get it at once on the pages that use it.',
            )}
            confirmLabel={t('Go back to it')}
            tone="default"
            disabled={!there || found?.length !== 0}
            data={{ checked: true }}
            form={BlockController.goBack.form({ ...type, version: id })}
        >
            <div role="status" className="space-y-2 text-sm/6">
                {problem ? (
                    <p className="text-danger">{problem}</p>
                ) : !there || !found ? (
                    <p>{t('The checks are running…')}</p>
                ) : (
                    found.length > 0 && (
                        <>
                            <p className="text-danger">
                                {t(
                                    'This version does not pass the checks of today, so you cannot go back to it.',
                                )}
                            </p>
                            <ViolationList violations={found} />
                        </>
                    )
                )}
            </div>
            {there && (
                <div className="max-h-[50svh] space-y-4 overflow-auto">
                    {names
                        .filter((name) => files[name] !== there[name])
                        .map((name) => (
                            <SourceFile
                                key={name}
                                name={name}
                                before={files[name]}
                                after={there[name]}
                            />
                        ))}
                </div>
            )}
        </ConfirmDialog>
    );
}
