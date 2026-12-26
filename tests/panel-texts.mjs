// The texts of the panel and their translations: see docs/panel-language.md.
//
//   node tests/panel-texts.mjs [path…]             what is missing or wrong, of these paths or of everything
//   node tests/panel-texts.mjs --unwrapped path…   what looks like a text and does not go through t() or __(). A hint and not a rule
import { globSync, readFileSync } from 'node:fs';
import { basename, dirname, join } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import ts from 'typescript';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const find = (...patterns) =>
    globSync(patterns, { cwd: root })
        .map((path) => path.replaceAll('\\', '/'))
        .sort();
const read = (path) => readFileSync(join(root, path), 'utf8');

/** Generated, copied from the modules, or a test. */
const leftOut =
    /^resources\/js\/(actions|routes|wayfinder|measurement|pages\/modules)\/|\.test\.tsx?$|\.d\.ts$/;
const scripts = () =>
    find(
        'resources/js/**/*.{ts,tsx}',
        'modules/*/resources/js/**/*.{ts,tsx}',
    ).filter((path) => !leftOut.test(path));
const php = () =>
    find(
        'app/**/*.php',
        'src/**/*.php',
        'bootstrap/app.php',
        'routes/*.php',
        'resources/views/**/*.php',
        'modules/*/{src,routes,resources/views}/**/*.php',
    );

/** "modules/shop" for a file of a module, and "" for one of the core. */
const homeOf = (path) => /^modules\/[^/]+/.exec(path)?.[0] ?? '';

const parse = (path, code) =>
    ts.createSourceFile(
        path,
        code,
        ts.ScriptTarget.Latest,
        true,
        path.endsWith('x') ? ts.ScriptKind.TSX : ts.ScriptKind.TS,
    );
const lineOf = (node) =>
    node.getSourceFile().getLineAndCharacterOfPosition(node.getStart()).line +
    1;

const takesText = ['t', 'tn', 'tx', 'msg'];

/** The texts an expression can be: a text, or a choice between texts. Null for what only runs can tell. */
function literals(node) {
    if (ts.isParenthesizedExpression(node)) {
        return literals(node.expression);
    }

    if (ts.isConditionalExpression(node)) {
        const [one, other] = [node.whenTrue, node.whenFalse].map(literals);

        return one && other && [...one, ...other];
    }

    return ts.isStringLiteralLike(node) ? [node.text] : null;
}

/** The keys in a script, each with its line, and what the check cannot accept. */
export function readScript(path, code) {
    const keys = [];
    const wrong = [];
    const source = parse(path, code);
    const names = new Set(
        source.statements
            .filter(
                (node) =>
                    ts.isImportDeclaration(node) &&
                    node.moduleSpecifier.text === '@/lib/t' &&
                    node.importClause?.namedBindings &&
                    ts.isNamedImports(node.importClause.namedBindings),
            )
            .flatMap((node) => node.importClause.namedBindings.elements)
            .map(({ name }) => name.text)
            .filter((name) => takesText.includes(name)),
    );

    const visit = (node, isInFunction) => {
        if (
            ts.isCallExpression(node) &&
            ts.isIdentifier(node.expression) &&
            names.has(node.expression.text)
        ) {
            const name = node.expression.text;
            const [text, second, third] = node.arguments;
            const context = { t: third, tx: third, msg: second }[name];
            const line = lineOf(node);
            const found = text ? literals(text) : null;

            if (!isInFunction && name !== 'msg') {
                wrong.push(
                    `${line}: ${name}() outside a function runs before the language is known: use msg() here, and t() where it is shown`,
                );
            }

            if (context && !ts.isStringLiteralLike(context)) {
                wrong.push(
                    `${line}: the context of ${name}() must be written there, and not a variable`,
                );
            } else if (found) {
                const about = context ? ` [${context.text}]` : '';
                keys.push(...found.map((key) => ({ key: key + about, line })));
            } else if (
                text &&
                (name === 'msg' ||
                    ts.isTemplateExpression(text) ||
                    ts.isBinaryExpression(text) ||
                    ts.isConditionalExpression(text))
            ) {
                wrong.push(
                    `${line}: the key of ${name}() must be a whole text, with its values as ":name"`,
                );
            }
        }

        ts.forEachChild(node, (child) =>
            visit(child, isInFunction || ts.isFunctionLike(node)),
        );
    };
    visit(source, false);

    return { keys, wrong };
}

const phpText = /'((?:[^'\\]|\\[\s\S])*)'|"((?:[^"\\]|\\[\s\S])*)"/;
const unescape = ([, single, double]) =>
    single === undefined
        ? double.replaceAll('\\n', '\n').replace(/\\(["\\$])/g, '$1')
        : single.replace(/\\(['\\])/g, '$1');

/** A key of a file such as lang/it/auth.php, or of lang/it/site.php of a module. */
const isOfFile = (key) => /^([\w-]+::)?[a-z_]+(\.[\w-]+)+$/.test(key);

export function readPhp(code) {
    const keys = [];
    const wrong = [];

    for (const call of code.matchAll(
        /(?<![\w>:$\\])(?:__|trans|trans_choice)\(/g,
    )) {
        const line = code.slice(0, call.index).split('\n').length;
        let rest = code.slice(call.index + call[0].length);
        const texts = [];
        let between = '';
        let depth = 0;

        // The first argument, up to its comma or to the end of the call.
        while (rest !== '') {
            const text = new RegExp(`^(?:${phpText.source})`).exec(rest);

            if (text) {
                texts.push({ text, before: between });
                between = '';
                rest = rest.slice(text[0].length);
                continue;
            }

            if (depth === 0 && /^[,)]/.test(rest)) {
                break;
            }

            depth += { '(': 1, '[': 1, ')': -1, ']': -1 }[rest[0]] ?? 0;
            between += rest[0];
            rest = rest.slice(1);
        }

        const all = texts.map(({ before }) => before).join('') + between;
        const isChoice = all.includes('?');
        const chosen = texts.filter(
            ({ before }) => !isChoice || /[?:]\s*$/.test(before),
        );

        if (
            texts.length > 0 &&
            (/(?<![.\d])\.(?![.\d])/.test(all) ||
                chosen.some(({ text }) =>
                    /(?<!\\)\$|\{\$/.test(text[2] ?? ''),
                ) ||
                (!isChoice && texts.length > 1))
        ) {
            wrong.push(
                `${line}: the key of __() must be a whole text, with its values as ":name"`,
            );
            continue;
        }

        keys.push(
            ...chosen
                .map(({ text }) => unescape(text))
                .filter((key) => !isOfFile(key))
                .map((key) => ({ key, line })),
        );
    }

    return { keys, wrong };
}

/** What a module says of itself in English, which the browser translates: the titles and descriptions that its provider gives to Modules. */
export function readProvider(code) {
    const text = `(?:${phpText.source})`.replaceAll(/\((?!\?)/g, '(?:');
    const calls = new RegExp(
        `->(?:(?:navigation|summary|setupStep)\\(\\s*${text},\\s*(${text})|dashboardList\\(\\s*${text},\\s*${text},\\s*(${text}),\\s*(${text}))`,
        'g',
    );

    return [...code.matchAll(calls)].flatMap((call) =>
        call
            .slice(1)
            .filter(Boolean)
            .map((found) => ({
                key: unescape(phpText.exec(found)),
                line: code.slice(0, call.index).split('\n').length,
            })),
    );
}

/**
 * The titles and descriptions in a JSON file, at any depth. The panel translates a description whole or sentence by sentence: see inSentences().
 *
 * @return {{key: string, line: null, sentences: string[]}[]}
 */
export const readTitles = (value) =>
    Object.entries(value ?? {}).flatMap(([name, inside]) => {
        if (typeof inside === 'object') {
            return readTitles(inside);
        }

        return ['title', 'description'].includes(name) &&
            typeof inside === 'string'
            ? [
                  {
                      key: inside,
                      line: null,
                      sentences:
                          inside.match(/\S.*?(?:[.!?](?=\s|$)|$)/gs) ?? [],
                  },
              ]
            : [];
    });

/** What a translation must keep: the values, the elements and the number of forms. */
const shapeOf = (text) =>
    [
        ...new Set(text.match(/(?<![\w/]):[a-z]\w*|<\/?\w+>/gi) ?? []),
        `${text.split('|').length} forms`,
    ]
        .sort((one, other) => one.localeCompare(other))
        .join(' ');

/**
 * @param  {string[]} [paths]  how the files to look at start. All without
 * @return {{count: number, problems: Record<string, string[]>}} by file
 */
export function check(paths = []) {
    const isAsked = (path) =>
        paths.length === 0 || paths.some((start) => path.startsWith(start));
    const problems = {};
    const report = (path, problem) => {
        if (isAsked(path)) {
            (problems[path] ??= []).push(problem);
        }
    };

    /** @type {{path: string, key: string, line: number|null, sentences?: string[]}[]} */
    const used = [];
    const same = new Set();

    for (const path of [...scripts(), ...php()]) {
        const { keys, wrong } = path.endsWith('.php')
            ? readPhp(read(path))
            : readScript(path, read(path));
        used.push(...keys.map((found) => ({ path, ...found })));
        wrong.forEach((problem) => report(path, problem));
    }

    for (const path of find('modules/*/src/*ServiceProvider.php')) {
        used.push(
            ...readProvider(read(path)).map((found) => ({ path, ...found })),
        );
    }

    // Those of a module are in its folder: the ones next to those of the core are copies.
    for (const path of find(
        'blocks/core/*/block.json',
        'modules/*/blocks/*/*/block.json',
    )) {
        // Not its "data", which only agents and developers read.
        const { title, description, props } = JSON.parse(read(path));
        used.push(
            ...readTitles({ title, description, props }).map((found) => ({
                path,
                ...found,
            })),
        );
    }

    for (const path of find('modules/*/composer.json')) {
        for (const { title, description, adds = [] } of Object.values(
            JSON.parse(read(path)).extra?.laravel?.narvi ?? {},
        )) {
            used.push(
                ...[title, description, ...adds]
                    .filter(Boolean)
                    .map((key) => ({ path, key, line: null })),
            );
        }
    }

    for (const path of find('lang/keys/*.json', 'modules/*/lang/keys/*.json')) {
        const { keys = [], same: words = [] } = JSON.parse(read(path));
        used.push(...keys.map((key) => ({ path, key, line: null })));
        words.forEach((word) => same.add(word));
    }

    for (const language of find('lang/*.json').map((path) =>
        basename(path, '.json'),
    )) {
        const dictionaries = find(`{lang,modules/*/lang}/${language}.json`).map(
            (path) => ({ path, words: JSON.parse(read(path)) }),
        );
        /** By home, so that a text of the core is never only in a module, which can be off. */
        const known = {};
        const first = {};

        for (const { path, words } of dictionaries) {
            const home = (known[homeOf(path)] ??= new Set());

            for (const [key, said] of Object.entries(words)) {
                const before = first[key];
                const plain = key.replace(/ \[[^\]]+\]$/, '');
                home.add(key);

                if (typeof said !== 'string' || said.trim() === '') {
                    report(path, `empty: ${JSON.stringify(key)}`);
                    continue;
                }

                if (said === plain && !same.has(plain)) {
                    report(
                        path,
                        `the same as in English: ${JSON.stringify(key)}. Is it right? Add it to "same" in lang/keys/`,
                    );
                }

                if (shapeOf(said) !== shapeOf(plain)) {
                    report(
                        path,
                        `other values, elements or forms than in English: ${JSON.stringify(key)}`,
                    );
                }

                if (before && before.said !== said) {
                    const words = `two translations of ${JSON.stringify(key)}: "${before.said}" in ${before.path}, "${said}" in ${path}`;
                    report(path, words);
                    report(before.path, words);
                }

                first[key] ??= { path, said };
            }

            const users = homeOf(path)
                ? used.filter((use) => homeOf(use.path) === homeOf(path))
                : used;
            const wanted = new Set(
                users.flatMap(({ key, sentences = [] }) => [key, ...sentences]),
            );
            Object.keys(words)
                .filter((key) => !wanted.has(key))
                .forEach((key) =>
                    report(path, `nothing uses ${JSON.stringify(key)}`),
                );
        }

        const missing = new Set();

        for (const { path, key: whole, line, sentences = [] } of used) {
            const isKnown = (key) =>
                known['']?.has(key) || known[homeOf(path)]?.has(key);

            for (const key of isKnown(whole)
                ? []
                : sentences.length > 0
                  ? sentences
                  : [whole]) {
                const id = JSON.stringify([path, key]);

                if (!isKnown(key) && !missing.has(id)) {
                    missing.add(id);
                    report(
                        path,
                        `${line === null ? '' : `${line}: `}no "${language}" for ${JSON.stringify(key)}`,
                    );
                }
            }
        }
    }

    return {
        count: Object.values(problems).flat().length,
        problems,
    };
}

export const inLines = ({ count, problems }) =>
    [
        ...Object.entries(problems).flatMap(([path, list]) => [
            path,
            ...list.map((problem) => `  ${problem}`),
        ]),
        `${count} to fix`,
    ].join('\n');

const shown =
    /^(title|label|description|placeholder|alt|hint|tip|text|name|message|detail|empty|heading|summary|legend|aria-(label|description|roledescription|placeholder|valuetext)|\w+(Label|Title|Text|Hint|Description))$/;

/** What looks like a text for people and is in no call of t(). */
function unwrapped(path) {
    const found = [];
    const code = read(path);

    if (path.endsWith('.php')) {
        code.split('\n').forEach((text, index) => {
            const isComment = /^\s*(\*|\/\/|\/\*|#)/.test(text);
            const bare = text.replace(/(__|trans_choice)\((['"]).*?\2/g, '');

            for (const [, , words] of isComment
                ? []
                : bare.matchAll(/(['"])(\p{Lu}[^'"]* [^'"]*)\1/gu)) {
                found.push(`${index + 1}: ${words}`);
            }
        });

        return found;
    }

    const add = (node, text) =>
        /\p{L}{2}/u.test(text) &&
        found.push(`${lineOf(node)}: ${text.trim().replace(/\s+/g, ' ')}`);

    const visit = (node, name) => {
        if (
            ts.isImportDeclaration(node) ||
            ts.isTypeNode(node) ||
            (ts.isCallExpression(node) &&
                ts.isIdentifier(node.expression) &&
                takesText.includes(node.expression.text))
        ) {
            // The values and the elements of a text can hold others.
            if (ts.isCallExpression(node)) {
                node.arguments.slice(1).forEach((child) => visit(child, null));
            }

            return;
        }

        if (ts.isJsxText(node)) {
            add(node, node.text);
        } else if (ts.isStringLiteralLike(node)) {
            if (
                (name && shown.test(name)) ||
                (name !== 'className' && /^\p{Lu}\p{Ll}/u.test(node.text))
            ) {
                add(node, node.text);
            }
        } else if (ts.isTemplateExpression(node)) {
            const text = [
                node.head.text,
                ...node.templateSpans.map(({ literal }) => literal.text),
            ].join('…');

            if (
                name !== 'className' &&
                /(^| )\p{L}{2,}( |[.,:]|$)/u.test(text)
            ) {
                add(node, text);
            }
        }

        const inside =
            ts.isJsxAttribute(node) || ts.isPropertyAssignment(node)
                ? node.name.getText().replace(/['"]/g, '')
                : ts.isCallExpression(node) || ts.isJsxElement(node)
                  ? null
                  : name;
        ts.forEachChild(node, (child) => visit(child, inside));
    };
    visit(parse(path, code), null);

    return found;
}

if (
    process.argv[1] &&
    import.meta.url === pathToFileURL(process.argv[1]).href
) {
    const [option, ...others] = process.argv.slice(2);

    if (option === '--unwrapped') {
        const problems = Object.fromEntries(
            [...scripts(), ...php()]
                .filter((path) =>
                    others.some((start) => path.startsWith(start)),
                )
                .map((path) => [path, unwrapped(path)])
                .filter(([, found]) => found.length > 0),
        );
        console.log(
            inLines({ count: Object.values(problems).flat().length, problems }),
        );
    } else {
        const result = check(process.argv.slice(2));
        console.log(inLines(result));
        process.exitCode = result.count > 0 ? 1 : 0;
    }
}
