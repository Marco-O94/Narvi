import { Head } from '@inertiajs/react';
import {
    BookOpen,
    Info,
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
import { Badge } from '@/components/ui/badge';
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
        title: 'MCP server guide',
        path: 'docs/mcp.md',
        text: 'The server in full: tokens, scopes, limits and every tool.',
    },
    {
        title: 'Skill: build a page',
        path: '.ai/skills/narvi-build-page/SKILL.md',
        text: 'For an agent that builds or changes a page.',
    },
    {
        title: 'Skill: create a block',
        path: '.ai/skills/narvi-create-block/SKILL.md',
        text: 'For an agent that creates a block.',
    },
    {
        title: 'Skill: check a block',
        path: '.ai/skills/narvi-verify-block/SKILL.md',
        text: 'For an agent that checks a block and fixes it.',
    },
];

const requests = [
    {
        label: 'A new page (write)',
        text: 'Build a pricing page with three plans and save it as a draft. Do not publish it.',
    },
    {
        label: 'A change to a page (write)',
        text: 'Read the home page and rewrite its first section to be shorter. Show me the new text before you save.',
    },
    {
        label: 'The look of the site (admin)',
        text: 'Suggest a calmer theme for this site. Try it with a dry run and tell me what would change.',
    },
    {
        label: 'A check (read)',
        text: 'Read every published page and list those without a description. Change nothing.',
    },
];

export default function Ai({
    groups,
    revisionsKept,
    placeholder,
    connect,
}: Props) {
    const guardrails = [
        ['Checked', 'Every change is validated. One that fails saves nothing.'],
        [
            'Recorded',
            'Every change made with a token is written to a log file on the server (storage/logs), with the name of the token.',
        ],
        [
            'Reversible',
            `Pages and site settings keep their last ${revisionsKept} versions. Only an administrator can restore those of the site.`,
        ],
        [
            'Limited',
            'You choose what a token can do: read, write or administer. An agent on the same computer as the site needs no token, and has no limit.',
        ],
        [
            'No code',
            'The tools take data. None of them writes or runs code on the server.',
        ],
    ];

    return (
        <>
            <Head title="AI development" />

            <Page>
                <PageHeader
                    title="Narvi works better with AI"
                    description="An agent builds the site through checked tools: it writes configuration, never code. A new page stays a draft until it is published."
                />

                <SectionCard icon={ShieldCheck} title="Safeguards">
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

                <SectionCard icon={Info} title="How it works">
                    <ol className="divide-y border-t text-sm/6">
                        <Step number={1} title="Connect an agent">
                            Copy a command from Connect, below, and run it in a
                            terminal.
                        </Step>
                        <Step number={2} title="It reads the site">
                            <ToolName name="get_site" /> and{' '}
                            <ToolName name="get_theme" /> say what is there,{' '}
                            <ToolName name="list_blocks" /> and{' '}
                            <ToolName name="get_block" /> what a page can hold.
                        </Step>
                        <Step number={3} title="It checks its draft">
                            <ToolName name="validate_page" /> names each
                            mistake, and the agent fixes it.
                        </Step>
                        <Step number={4} title="It saves">
                            <ToolName name="save_page" /> stores a new page as a
                            draft, which visitors cannot see.
                        </Step>
                        <Step number={5} title="You publish">
                            Review the draft in Pages and publish it there, or
                            ask the agent to call{' '}
                            <ToolName name="publish_page" />.
                        </Step>
                    </ol>
                </SectionCard>

                <SectionCard
                    icon={Plug}
                    title="Connect"
                    description="An agent is an AI app such as Claude Code. It connects to Narvi through MCP, a standard way to give an AI app tools. Choose one way: both give the same tools."
                >
                    <div className="grid gap-x-10 gap-y-8 border-t pt-5 md:pt-6 xl:grid-cols-[2fr_3fr]">
                        <div className="min-w-0 space-y-5">
                            <Way title="The agent runs on the same computer as the site">
                                It needs no token, so nothing limits it: it can
                                use every tool, and its calls are not in the
                                log.
                            </Way>
                            <CopyField
                                kind="code"
                                label="For Claude Code: run this in a terminal, in the folder of the site"
                                value={connect.local.claude}
                            />
                            <CopyField
                                kind="code"
                                label="Command for any other client"
                                value={connect.local.server}
                            />
                            <CopyField
                                kind="code"
                                label="The same command as JSON"
                                value={json(connect.local.config)}
                            />
                            <p className="max-w-[72ch] text-sm/6 text-muted-foreground">
                                The client must start it in the folder of the
                                site. If it cannot, write the full path of
                                artisan.
                            </p>
                        </div>
                        <div className="min-w-0 space-y-5">
                            <Way title="The agent runs somewhere else (HTTP)">
                                It signs in with a token, which works like a
                                password for one agent. Create one in{' '}
                                <TextLink href={tokens()}>
                                    Access tokens
                                </TextLink>
                                : choose Write to build pages, Read to only
                                look, or Admin to also change the theme, the
                                header and the blocks. Then put it in place of{' '}
                                {placeholder}. Only an administrator can create
                                an admin token.
                            </Way>
                            <CopyField
                                kind="code"
                                label="Address"
                                value={connect.http.endpoint}
                            />
                            <CopyField
                                kind="code"
                                label="For Claude Code: run this in a terminal"
                                value={connect.http.claude}
                            />
                            <CopyField
                                kind="code"
                                label="Configuration for any other client"
                                value={json(connect.http.config)}
                            />
                            <p className="max-w-[72ch] text-sm/6 text-muted-foreground">
                                Use HTTPS: over plain HTTP others can read the
                                token on the way. Keep it out of files that you
                                share. Any token can also read the data of
                                modules, such as messages from visitors.
                            </p>
                        </div>
                    </div>
                    <p className="mt-5 text-sm/6 text-muted-foreground">
                        Some clients use other names for the fields of the JSON.
                    </p>
                </SectionCard>

                <SectionCard
                    icon={ListChecks}
                    title="What an agent can do"
                    description="The badge is the scope that a token needs. Write includes read, and admin includes both. A tool that changes something can first do a dry run: it says what would change and saves nothing."
                    flush
                >
                    <div className="@container divide-y">
                        {groups.map(({ title, tools }) => (
                            <div
                                key={title}
                                className="grid gap-x-8 gap-y-1 px-5 py-4 md:px-6 @4xl:grid-cols-[10rem_1fr]"
                            >
                                <h3 className="py-2 text-sm/6 font-semibold">
                                    {title}
                                </h3>
                                <ul className="min-w-0 divide-y">
                                    {tools.map((tool) => (
                                        <ToolRow key={tool.name} tool={tool} />
                                    ))}
                                </ul>
                            </div>
                        ))}
                    </div>
                </SectionCard>

                <SectionCard
                    icon={MessageSquareText}
                    title="Try it"
                    description="Paste one of these to a connected agent. The word in brackets is the scope that its token needs."
                >
                    <div className="grid gap-x-10 gap-y-5 xl:grid-cols-2">
                        {requests.map(({ label, text }) => (
                            <CopyField
                                key={label}
                                kind="text"
                                label={label}
                                value={text}
                            />
                        ))}
                    </div>
                </SectionCard>

                <SectionCard
                    icon={BookOpen}
                    title="Read more"
                    description="These open on GitHub. A skill is a guide written for an agent."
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
                                    {title}
                                    <span className="sr-only"> (new tab)</span>
                                </a>
                                <span className="max-w-[72ch] text-muted-foreground">
                                    {text}
                                </span>
                            </li>
                        ))}
                    </ul>
                </SectionCard>
            </Page>
        </>
    );
}

function Step({
    number,
    title,
    children,
}: {
    number: number;
    title: string;
    children: ReactNode;
}) {
    return (
        <li className="grid grid-cols-[1.5rem_1fr] gap-x-3 py-3 last:pb-0 lg:grid-cols-[1.5rem_12rem_1fr]">
            <span
                aria-hidden="true"
                className="text-muted-foreground tabular-nums"
            >
                {number}
            </span>
            <h3 className="font-medium">{title}</h3>
            <p className="max-w-[72ch] text-muted-foreground max-lg:col-start-2">
                {children}
            </p>
        </li>
    );
}

/** AiTest checks that the server has each name written here. */
function ToolName({ name }: { name: string }) {
    return (
        <code className="font-mono text-[0.8125rem] text-foreground">
            {name}
        </code>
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
            <Badge
                variant={tool.scope === 'read' ? 'secondary' : 'outline'}
                className="@2xl:order-last"
            >
                <span className="sr-only">Scope: </span>
                {tool.scope}
            </Badge>
            <p className="max-w-[72ch] text-muted-foreground @max-2xl:col-span-2">
                {tool.description}.
                {tool.installs &&
                    ' Needs admin if the page comes with new blocks.'}
                {/* Only what the badge and the text above the list do not say. */}
                {!tool.writes && tool.scope !== 'read' && ' Only reads.'}
                {tool.writes && !tool.dryRun && ' Has no dry run.'}
            </p>
        </li>
    );
}

function json(config: object): string {
    return JSON.stringify(config, null, 2);
}

Ai.layout = {
    breadcrumbs: [{ title: 'AI', href: ai() }],
};
