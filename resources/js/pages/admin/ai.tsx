import { Head } from '@inertiajs/react';
import {
    BookOpen,
    ChevronRight,
    ListChecks,
    MessageSquareText,
    Plug,
    ShieldCheck,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { CopyField } from '@/components/copy-field';
import { Page, PageHeader } from '@/components/page';
import { SectionCard } from '@/components/section-card';
import TextLink from '@/components/text-link';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { msg, t, tn, tx } from '@/lib/t';
import { ai } from '@/routes/admin';
import { index as tokens } from '@/routes/tokens';

type McpTool = {
    name: string;
    description: string;
    scope: 'read' | 'write' | 'admin';
    writes: boolean;
    dryRun: boolean;
    /** It can install blocks too, and then needs the scope "admin". */
    installs: boolean;
};

type Props = {
    groups: { title: string; tools: McpTool[] }[];
    revisionsKept: number;
    /** What stands for the token in the examples. */
    placeholder: string;
    connect: {
        local: { server: string; claude: string; config: object };
        http: { endpoint: string; claude: string; config: object };
    };
};

const repository = 'https://github.com/Marco-O94/Narvi/blob/main';

const reading = [
    {
        title: msg('MCP server guide'),
        path: 'docs/mcp.md',
        text: msg('The server in full: tokens, scopes, limits and every tool.'),
    },
    {
        title: msg('Skill: build a page'),
        path: '.ai/skills/narvi-build-page/SKILL.md',
        text: msg('For an agent that builds or changes a page.'),
    },
    {
        title: msg('Skill: create a block'),
        path: '.ai/skills/narvi-create-block/SKILL.md',
        text: msg('For an agent that creates a block.'),
    },
    {
        title: msg('Skill: check a block'),
        path: '.ai/skills/narvi-verify-block/SKILL.md',
        text: msg('For an agent that checks a block and fixes it.'),
    },
];

const requests = [
    {
        label: msg('A new page (write)'),
        text: msg(
            'Build a pricing page with three plans and save it as a draft. Do not publish it.',
        ),
    },
    {
        label: msg('A change to a page (write)'),
        text: msg(
            'Read the home page and rewrite its first section to be shorter. Show me the new text before you save.',
        ),
    },
    {
        label: msg('The look of the site (admin)'),
        text: msg(
            'Suggest a calmer theme for this site. Try it with a dry run and tell me what would change.',
        ),
    },
    {
        label: msg('A check (read)'),
        text: msg(
            'Read every published page and list those without a description. Change nothing.',
        ),
    },
];

export default function Ai({
    groups,
    revisionsKept,
    placeholder,
    connect,
}: Props) {
    const guardrails = [
        [t('Drafts'), t('A new page stays a draft until it is published.')],
        [
            t('Checked'),
            t('Every change is validated. One that fails saves nothing.'),
        ],
        [
            t('Recorded'),
            t(
                'Every change made with a token is written to a log file on the server (storage/logs), with the name of the token.',
            ),
        ],
        [
            t('Reversible'),
            t(
                'Pages and site settings keep their last :count versions. Only an administrator can restore those of the site.',
                { count: revisionsKept },
            ),
        ],
        [
            t('Limited'),
            t(
                'You choose what a token can do: read, write or administer. An agent on the same computer as the site needs no token, and has no limit.',
            ),
        ],
        [
            t('No code'),
            t(
                'The tools take data. None of them writes or runs code on the server.',
            ),
        ],
    ];

    return (
        <>
            <Head title={t('AI')} />

            <Page>
                <PageHeader
                    title={t('AI')}
                    description={t(
                        'Connect an AI agent to build and change this site.',
                    )}
                />

                <SectionCard
                    icon={Plug}
                    title={t('Connect')}
                    description={t(
                        'An agent is an AI app such as Claude Code. It connects to Narvi through MCP, a standard way to give an AI app tools. Choose one way: both give the same tools.',
                    )}
                >
                    <div className="grid gap-x-10 gap-y-8 border-t pt-5 md:pt-6 xl:grid-cols-[2fr_3fr]">
                        <div className="min-w-0 space-y-5">
                            <Way
                                title={t(
                                    'The agent runs on the same computer as the site',
                                )}
                            >
                                {t(
                                    'It needs no token, so nothing limits it: it can use every tool, and its calls are not in the log.',
                                )}
                            </Way>
                            <CopyField
                                kind="code"
                                label={t(
                                    'For Claude Code: run this in a terminal, in the folder of the site',
                                )}
                                value={connect.local.claude}
                            />
                            <CopyField
                                kind="code"
                                label={t('Command for any other client')}
                                value={connect.local.server}
                            />
                            <CopyField
                                kind="code"
                                label={t('The same command as JSON')}
                                value={json(connect.local.config)}
                            />
                            <p className="max-w-[72ch] text-sm/6 text-muted-foreground">
                                {t(
                                    'The client must start it in the folder of the site. If it cannot, write the full path of artisan.',
                                )}
                            </p>
                        </div>
                        <div className="min-w-0 space-y-5">
                            <Way
                                title={t(
                                    'The agent runs somewhere else (HTTP)',
                                )}
                            >
                                {tx(
                                    'It signs in with a token, which works like a password for one agent. Create one in <a>Access tokens</a>: choose Write to build pages, Read to only look, or Admin to also change the theme, the header and the blocks. Then put it in place of :placeholder. Only an administrator can create an admin token.',
                                    {
                                        a: (words) => (
                                            <TextLink href={tokens()}>
                                                {words}
                                            </TextLink>
                                        ),
                                        placeholder,
                                    },
                                )}
                            </Way>
                            <CopyField
                                kind="code"
                                label={t('Address')}
                                value={connect.http.endpoint}
                            />
                            <CopyField
                                kind="code"
                                label={t(
                                    'For Claude Code: run this in a terminal',
                                )}
                                value={connect.http.claude}
                            />
                            <CopyField
                                kind="code"
                                label={t('Configuration for any other client')}
                                value={json(connect.http.config)}
                            />
                            <p className="max-w-[72ch] text-sm/6 text-muted-foreground">
                                {t(
                                    'Use HTTPS: over plain HTTP others can read the token on the way. Keep it out of files that you share. Any token can also read the data of modules, such as messages from visitors.',
                                )}
                            </p>
                        </div>
                    </div>
                    <p className="mt-5 text-sm/6 text-muted-foreground">
                        {t(
                            'Some clients use other names for the fields of the JSON.',
                        )}
                    </p>
                </SectionCard>

                <SectionCard icon={ShieldCheck} title={t('Safeguards')}>
                    <dl className="divide-y border-t text-sm/6">
                        {guardrails.map(([name, text]) => (
                            <div
                                key={name}
                                className="grid py-3 last:pb-0 lg:grid-cols-[15rem_1fr]"
                            >
                                <dt className="font-medium">{name}</dt>
                                <dd className="max-w-[72ch] text-muted-foreground">
                                    {text}
                                </dd>
                            </div>
                        ))}
                    </dl>
                </SectionCard>

                <SectionCard
                    icon={ListChecks}
                    title={t('What an agent can do')}
                    description={t(
                        'The word at the end of a row is the scope that a token needs. Write includes read, and admin includes both. A tool that changes something can first do a dry run: it says what would change and saves nothing.',
                    )}
                    flush
                >
                    <div className="@container divide-y">
                        {groups.map(({ title, tools }) => (
                            <Collapsible key={tools[0].name}>
                                <h3 className="text-sm/6 font-semibold">
                                    <CollapsibleTrigger className="group flex w-full items-center gap-2 px-5 py-3 text-left transition-colors outline-none hover:bg-muted/50 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:ring-inset md:px-6">
                                        <ChevronRight
                                            aria-hidden="true"
                                            className="size-4 shrink-0 text-muted-foreground transition-transform group-data-[state=open]:rotate-90"
                                        />
                                        {t(title)}
                                        <span className="ml-auto font-normal text-muted-foreground tabular-nums">
                                            {tn(
                                                ':count tool|:count tools',
                                                tools.length,
                                            )}
                                        </span>
                                    </CollapsibleTrigger>
                                </h3>
                                <CollapsibleContent>
                                    <ul className="divide-y px-5 pb-3 pl-11 md:px-6 md:pl-12">
                                        {tools.map((tool) => (
                                            <ToolRow
                                                key={tool.name}
                                                tool={tool}
                                            />
                                        ))}
                                    </ul>
                                </CollapsibleContent>
                            </Collapsible>
                        ))}
                    </div>
                </SectionCard>

                <SectionCard
                    icon={MessageSquareText}
                    title={t('Try it')}
                    description={t(
                        'Paste one of these to a connected agent. The word in brackets is the scope that its token needs.',
                    )}
                >
                    <div className="grid gap-x-10 gap-y-5 xl:grid-cols-2">
                        {requests.map(({ label, text }) => (
                            <CopyField
                                key={label}
                                kind="text"
                                label={t(label)}
                                value={t(text)}
                            />
                        ))}
                    </div>
                </SectionCard>

                <SectionCard
                    icon={BookOpen}
                    title={t('Read more')}
                    description={t(
                        'These open on GitHub. A skill is a guide written for an agent.',
                    )}
                >
                    <ul className="divide-y border-t text-sm/6">
                        {reading.map(({ title, path, text }) => (
                            <li
                                key={path}
                                className="grid py-3 last:pb-0 lg:grid-cols-[15rem_1fr]"
                            >
                                <a
                                    href={`${repository}/${path}`}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="justify-self-start underline decoration-muted-foreground/60 underline-offset-4 transition-colors hover:decoration-current"
                                >
                                    {t(title)}
                                    <span className="sr-only">
                                        {' '}
                                        {t('(new tab)')}
                                    </span>
                                </a>
                                <span className="max-w-[72ch] text-muted-foreground">
                                    {t(text)}
                                </span>
                            </li>
                        ))}
                    </ul>
                </SectionCard>
            </Page>
        </>
    );
}

function Way({ title, children }: { title: string; children: ReactNode }) {
    return (
        <div className="space-y-1 text-sm/6">
            <h3 className="font-semibold">{title}</h3>
            <p className="max-w-prose text-muted-foreground">{children}</p>
        </div>
    );
}

function ToolRow({ tool }: { tool: McpTool }) {
    return (
        <li className="grid grid-cols-[1fr_auto] items-start gap-x-6 gap-y-1 py-2.5 text-sm/6 @2xl:grid-cols-[13rem_1fr_auto]">
            <code className="font-mono text-[0.8125rem]/6 wrap-anywhere">
                {tool.name}
            </code>
            <span className="text-muted-foreground @2xl:order-last">
                {tx('<sr>Scope: </sr>:scope', {
                    sr: (words) => <span className="sr-only">{words}</span>,
                    scope: t(tool.scope, {}, 'scope'),
                })}
            </span>
            <p className="max-w-[72ch] text-muted-foreground @max-2xl:col-span-2">
                {t(tool.description)}.
                {tool.installs &&
                    ` ${t('Needs admin if the page comes with new blocks.')}`}
                {/* Only what the scope and the text above the list do not say. */}
                {!tool.writes &&
                    tool.scope !== 'read' &&
                    ` ${t('Only reads.')}`}
                {tool.writes && !tool.dryRun && ` ${t('Has no dry run.')}`}
            </p>
        </li>
    );
}

function json(config: object): string {
    return JSON.stringify(config, null, 2);
}

Ai.layout = () => ({
    breadcrumbs: [{ title: t('AI'), href: ai() }],
});
