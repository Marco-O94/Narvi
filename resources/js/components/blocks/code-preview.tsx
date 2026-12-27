import { useEffect, useRef, useState } from 'react';
import type { Example, PreviewReport } from '@/blocks/preview-runtime';
import { t } from '@/lib/t';

type Preview = {
    type: string;
    /** What buildSource() made. */
    built: string;
    /** Each with its tree as the registry gives it when nothing is held. */
    examples: Example[];
    /** The CSS of App\Theme for the site. */
    theme: string;
    isDark: boolean;
};

const inTag = (value: unknown) =>
    JSON.stringify(value).replaceAll('<', '\\u003c');

/**
 * The whole document of the frame. It holds all that it needs, and its policy lets it ask nobody for anything: no image, font or address. The
 * scripts are those written here, and the files that these make in the memory of the frame.
 */
export async function previewDocument({
    theme,
    isDark,
    ...work
}: Preview): Promise<string> {
    const [{ default: runtime }, { default: style }] = await Promise.all([
        import('virtual:narvi-preview'),
        import('../../../css/app.css?inline'),
    ]);
    const nonce = crypto.randomUUID();
    const inStyle = (css: string) => css.replaceAll('</', '<\\/');

    return `<!DOCTYPE html>
<html class="${isDark ? 'dark' : ''}" style="color-scheme: ${isDark ? 'dark' : 'light'}">
<head>
<meta charset="utf-8">
<meta http-equiv="Content-Security-Policy" content="default-src 'none'; script-src 'nonce-${nonce}' blob:; style-src 'unsafe-inline'; img-src data:; base-uri 'none'; form-action 'none'">
<meta name="viewport" content="width=device-width">
<style>${inStyle(style)}</style>
<style>${inStyle(theme)}</style>
</head>
<body class="font-sans antialiased">
<div id="app"></div>
<script type="application/json" id="work">${inTag(work)}</script>
<script type="application/json" id="runtime">${inTag(runtime)}</script>
<script nonce="${nonce}">
import(URL.createObjectURL(new Blob([JSON.parse(document.getElementById('runtime').textContent)], { type: 'text/javascript' })));
</script>
</body>
</html>`;
}

/**
 * The examples of a block with code that nobody approved yet. Its code runs here and nowhere else in the panel: in a frame of no origin, which
 * has no session, reads nothing of the page around it and has no network. Never give this frame "allow-same-origin".
 */
export function CodePreview({
    onReport,
    onProblem,
    width,
    ...preview
}: Preview & {
    /** In pixels, of the page that the examples are on. */
    width: number;
    /** Called each time that the frame says something: null when it starts, and then the examples that do not render, once all have been tried. */
    onReport: (failures: PreviewReport['failures']) => void;
    /** The panel could not load what draws the frame. That says nothing of the block. */
    onProblem: (error: unknown) => void;
}) {
    const frame = useRef<HTMLIFrameElement>(null);
    const [content, setContent] = useState<string>();
    const [height, setHeight] = useState(0);
    const key = JSON.stringify(preview);
    /** The document that the frame has loaded. */
    const loaded = useRef<string>(undefined);

    useEffect(() => {
        let isHere = true;

        previewDocument(JSON.parse(key) as Preview).then(
            (content) => isHere && setContent(content),
            (error: unknown) => isHere && onProblem(error),
        );

        return () => {
            isHere = false;
        };
    }, [key, onProblem]);

    useEffect(() => {
        const listen = ({ source, data }: MessageEvent) => {
            const report = data as PreviewReport | null;

            if (
                source === frame.current?.contentWindow &&
                report?.narvi === 'preview'
            ) {
                // It keeps its height while it starts again, in other colours.
                if (report.failures) {
                    setHeight(Math.min(Number(report.height) || 0, 20_000));
                }

                onReport(report.failures);
            }
        };
        window.addEventListener('message', listen);

        return () => window.removeEventListener('message', listen);
    }, [onReport]);

    return (
        <iframe
            ref={frame}
            title={t('Preview')}
            sandbox="allow-scripts"
            srcDoc={content}
            // A second load of the same document is another page in the frame: the block went there, and nobody approves what is not shown.
            onLoad={() => {
                if (content && loaded.current === content) {
                    setContent('');
                    onReport([
                        {
                            example: null,
                            message: 'The block left the preview.',
                        },
                    ]);
                }

                loaded.current = content;
            }}
            style={{ width, height }}
            className="max-w-none"
        />
    );
}
