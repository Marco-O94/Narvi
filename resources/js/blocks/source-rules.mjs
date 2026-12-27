// The rules on the source of a component. They parse it and never run it, in Node for `php artisan narvi:verify` (verify-source.mjs) and in the
// browser of an administrator. They list what a block may use: what is not listed is refused, not what looks dangerous.
import ts from 'typescript';

const K = ts.SyntaxKind;

/** The components of the interface that a block may use. Not the sidebar, which writes a cookie and listens to the window. A test compares them with their files. */
export const uiComponents =
    'alert avatar backdrop badge block-button breadcrumb button calendar card carousel checkbox collapsible details-menu dialog dropdown-menu input input-otp label navigation-menu page-link popover select separator sheet skeleton sonner spinner switch tabs textarea toggle toggle-group tooltip'.split(
        ' ',
    );

/**
 * What may be imported, by name. A type can be imported from any of these modules.
 *
 * @type {[RegExp, RegExp, string][]}
 */
export const modules = [
    [
        /^react$/,
        /^(Fragment|useEffect|useId|useMemo|useReducer|useState)$/,
        'Fragment, useEffect, useId, useMemo, useReducer and useState',
    ],
    // "Icon" and "createLucideIcon" build any element from data.
    [/^lucide-react$/, /^(?!Icon$)[A-Z]/, 'the icons'],
    [/^clsx$/, /^(clsx|default)$/, 'clsx'],
    [/^class-variance-authority$/, /^(cva|cx)$/, 'cva and cx'],
    [
        new RegExp(`^@/components/ui/(${uiComponents.join('|')})$`),
        /^[A-Z]|Variants$/,
        'the components and their variants',
    ],
    [/^@\/lib\/utils$/, /^cn$/, 'cn'],
    [
        /^@\/blocks\/actions$/,
        /^(ActionButton|useTarget)$/,
        'ActionButton and useTarget',
    ],
    [/^@\/blocks\/canvas$/, /^Canvas$/, 'Canvas'],
    [
        /^@\/blocks\/movement$/,
        /^(Reveal|useMovement)$/,
        'Reveal and useMovement',
    ],
    [/^@\/lib\/block-form$/, /^BlockForm$/, 'BlockForm'],
    [
        /^@\/lib\/block-image$/,
        /^(BlockImage|ImageCredit)$/,
        'BlockImage and ImageCredit',
    ],
    [/^@\/lib\/block-text$/, /^BlockText$/, 'BlockText'],
    [
        /^@\/lib\/consent$/,
        /^Consent(Banner|Button)$/,
        'ConsentBanner and ConsentButton',
    ],
    [/^@\/lib\/measure$/, /^measure$/, 'measure'],
    [/^@\/lib\/own$/, /^own$/, 'own'],
    [/^@\/lib\/safe-url$/, /^safeUrl$/, 'safeUrl'],
    [/^@\/lib\/use-now$/, /^useNow$/, 'useNow'],
];

/** The only names from outside the file. None reaches the page, the network or the code of the block. */
const globals = new Set(
    'undefined NaN Infinity Array Boolean Date Intl Map Math Number RegExp Set String decodeURIComponent encodeURIComponent isFinite isNaN parseFloat parseInt'.split(
        ' ',
    ),
);
/** They get told what to use in their place. */
const timers =
    /^((request|cancel)AnimationFrame|(set|clear)(Interval|Timeout)|performance)$/;

/** The others could copy an object or hand out what is inside a component. */
const globalMembers = /^(Object\.(entries|hasOwn|keys|values)|JSON\.parse)$/;

/**
 * Names that lead from any value to Function, change an object, or lead from an element to the page. React writes to an
 * object with "then" when it renders it.
 */
const members =
    /^(constructor|then|prototype|__\w+__|\$\$typeof|call|apply|bind|assign|define(Property|Properties)|getOwnPropert\w+|[gs]etPrototypeOf|fromEntries|dangerouslySetInnerHTML|(inner|outer)HTML|insertAdjacent\w+|ownerDocument|defaultView|content(Window|Document)|nativeEvent|_owner)$/;

/** Read from an element or an icon, these are the function behind it, which could be called with props that nobody checked. */
const componentMembers = /^(type|render)$/;

/** Given away without a call, these could change an object that was checked: list.forEach([].push, object). */
const mutators =
    /^(copyWithin|fill|pop|push|reverse|shift|sort|splice|unshift)$/;

const elements = new Set(
    `a abbr address article aside audio b bdi bdo blockquote br button caption cite code col colgroup data dd del details
    dfn dialog div dl dt em fieldset figcaption figure footer h1 h2 h3 h4 h5 h6 header hgroup hr i iframe input ins kbd
    label legend li main mark menu meter nav ol optgroup option output p pre progress q rp rt ruby s samp search section
    select small source span strong sub summary sup table tbody td textarea tfoot th thead time tr track u ul var video wbr
    svg circle clipPath defs ellipse g line linearGradient marker mask path pattern polygon polyline radialGradient rect
    stop symbol text textPath tspan`.split(/\s+/),
);

const nodes = new Set([
    K.ArrayBindingPattern,
    K.ArrayLiteralExpression,
    K.ArrowFunction,
    K.AsExpression,
    K.BinaryExpression,
    K.BindingElement,
    K.Block,
    K.BreakStatement,
    K.CallExpression,
    K.CaseBlock,
    K.CaseClause,
    K.CatchClause,
    K.ConditionalExpression,
    K.ContinueStatement,
    K.DefaultClause,
    K.ElementAccessExpression,
    K.EmptyStatement,
    K.ExportAssignment,
    K.ExportDeclaration,
    K.ExportSpecifier,
    K.ExpressionStatement,
    K.ForOfStatement,
    K.ForStatement,
    K.FunctionDeclaration,
    K.FunctionExpression,
    K.Identifier,
    K.IfStatement,
    K.JsxAttribute,
    K.JsxAttributes,
    K.JsxClosingFragment,
    K.JsxElement,
    K.JsxExpression,
    K.JsxFragment,
    K.JsxOpeningElement,
    K.JsxOpeningFragment,
    K.JsxSelfClosingElement,
    K.JsxSpreadAttribute,
    K.JsxText,
    K.JsxTextAllWhiteSpaces,
    K.NamedExports,
    K.NewExpression,
    K.NoSubstitutionTemplateLiteral,
    K.NonNullExpression,
    K.NumericLiteral,
    K.ObjectBindingPattern,
    K.ObjectLiteralExpression,
    K.OmittedExpression,
    K.Parameter,
    K.ParenthesizedExpression,
    K.PostfixUnaryExpression,
    K.PrefixUnaryExpression,
    K.PropertyAccessExpression,
    K.PropertyAssignment,
    K.RegularExpressionLiteral,
    K.ReturnStatement,
    K.SatisfiesExpression,
    K.ShorthandPropertyAssignment,
    K.SpreadAssignment,
    K.SpreadElement,
    K.StringLiteral,
    K.SwitchStatement,
    K.TemplateExpression,
    K.TemplateHead,
    K.TemplateMiddle,
    K.TemplateSpan,
    K.TemplateTail,
    K.ThrowStatement,
    K.TryStatement,
    K.TypeOfExpression,
    K.VariableDeclaration,
    K.VariableDeclarationList,
    K.VariableStatement,
    K.WhileStatement,
    // Words. "this", "import", "async" and "declare" are left out on purpose.
    K.DefaultKeyword,
    K.ExportKeyword,
    K.FalseKeyword,
    K.InKeyword,
    K.InstanceOfKeyword,
    K.NullKeyword,
    K.TrueKeyword,
]);

/** The start of an address written in the code: nothing that follows can change its scheme or its site. */
const fixedUrl = /^(https:\/\/[\w.-]+([/?#]|$)|\/([\w.?#-]|$)|#|mailto:|tel:)/;
const fixedSite = /^https:\/\/[\w.-]+\//;

const addresses = /^(href|src|cite|poster|data|background|xlinkHref)$/;
/** The same attributes written in a way that React does not know, so the browser could read both: "SRC", "xlink:href". */
const otherSpelling = /:|^(href|src|cite|poster|data|background|xlinkHref)$/i;
const refusedProps =
    /^(action|formAction|srcSet|imageSrcSet|srcDoc|ping|attributionSrc|iconNode)$/i;
const targets = /^_(blank|self|parent|top)$/;
/** Handlers of the interface components that receive a value and not an event. */
const valueHandlers = /^on(Open|Value|Checked|Pressed)Change$/;
const eventMembers =
    /^(preventDefault|stopPropagation|key|shiftKey|ctrlKey|altKey|metaKey|client[XY]|pointerType|(currentTarget|target)\.(value|checked|open))$/;

/** The components of the interface that run actions by themselves. A test compares them with their files. */
export const targetComponents = ['carousel', 'details-menu', 'tabs'];

const fileName = 'index.tsx';

/** A program of one file that knows nothing else, so that the answer is the same wherever it runs. */
function parse(source) {
    const options = {
        noLib: true,
        noResolve: true,
        types: [],
        jsx: ts.JsxEmit.Preserve,
        target: ts.ScriptTarget.ESNext,
        moduleDetection: ts.ModuleDetectionKind.Force,
    };
    const host = {
        getSourceFile: (path, target) =>
            path === fileName
                ? ts.createSourceFile(path, source, target)
                : undefined,
        fileExists: (path) => path === fileName,
        readFile: (path) => (path === fileName ? source : undefined),
        getDefaultLibFileName: () => 'lib.d.ts',
        getCurrentDirectory: () => '',
        getCanonicalFileName: (path) => path,
        useCaseSensitiveFileNames: () => true,
        getNewLine: () => '\n',
        writeFile: () => {},
    };

    return ts.createProgram([fileName], options, host);
}

/**
 * Build a source that checkSource() accepts, with the parser that read it there: what was checked and what runs are then the same reading of the
 * text. A second compiler could read a part of it in another way, and that part would run unchecked.
 *
 * @param {string} source the content of index.tsx
 * @returns {{ code: string, imports: string[], errors: { text: string, location: { line: number, column: number } | null }[] }}
 */
export function emitSource(source) {
    const { outputText, diagnostics = [] } = ts.transpileModule(source, {
        fileName,
        reportDiagnostics: true,
        compilerOptions: {
            module: ts.ModuleKind.CommonJS,
            target: ts.ScriptTarget.ES2022,
            jsx: ts.JsxEmit.ReactJSX,
            removeComments: true,
            newLine: ts.NewLineKind.LineFeed,
        },
    });
    const refused = [];
    /**
     * The built code says "exports", "require" and "module" for what the page gives it, and turns a name that the file exports into a member of
     * "exports". With a name of the block for one of the three, it would write to an object of the block instead, unchecked.
     *
     * @param {ts.Node} node
     */
    const reserved = (node) => {
        const isExport =
            (ts.isExportDeclaration(node) && !node.isTypeOnly) ||
            (ts.canHaveModifiers(node) &&
                !ts.isTypeAliasDeclaration(node) &&
                !ts.isInterfaceDeclaration(node) &&
                ts
                    .getModifiers(node)
                    ?.some(
                        ({ kind }) => kind === ts.SyntaxKind.ExportKeyword,
                    ) &&
                !ts
                    .getModifiers(node)
                    ?.some(
                        ({ kind }) => kind === ts.SyntaxKind.DefaultKeyword,
                    ));
        const text = isExport
            ? 'A block that comes in at runtime exports its component alone, with "export default".'
            : ts.isIdentifier(node) &&
                /^(exports|require|module)$/.test(node.text)
              ? `A block that comes in at runtime does not use the name "${node.text}". Choose another.`
              : null;

        if (text) {
            const at = node
                .getSourceFile()
                .getLineAndCharacterOfPosition(node.getStart());
            refused.push({
                text,
                location: { line: at.line + 1, column: at.character },
            });
        }

        ts.forEachChild(node, reserved);
    };
    reserved(
        ts.createSourceFile(fileName, source, ts.ScriptTarget.ESNext, true),
    );

    const imports = new Set();
    /** @param {ts.Node} node */
    const visit = (node) => {
        if (
            ts.isCallExpression(node) &&
            ts.isIdentifier(node.expression) &&
            node.expression.text === 'require' &&
            ts.isStringLiteralLike(node.arguments[0])
        ) {
            imports.add(node.arguments[0].text);
        }

        ts.forEachChild(node, visit);
    };
    visit(ts.createSourceFile('index.js', outputText, ts.ScriptTarget.ES2022));

    return {
        code: outputText,
        imports: [...imports],
        errors: refused.concat(
            diagnostics.map(({ file, start, messageText }) => {
                const at =
                    file && start !== undefined
                        ? file.getLineAndCharacterOfPosition(start)
                        : null;

                return {
                    text: ts.flattenDiagnosticMessageText(messageText, ' '),
                    location: at && { line: at.line + 1, column: at.character },
                };
            }),
        ),
    };
}

/**
 * @param {string} source the content of index.tsx
 * @param {{ props: { properties: Record<string, { role?: string }> }, actions?: string[] }} block the content of block.json, after PHP checked it
 * @returns {{ path: string, rule: string, message: string, found: string | null }[]}
 */
export function checkSource(source, block) {
    const program = parse(source);
    const checker = program.getTypeChecker();
    const file = program.getSourceFile(fileName);
    const violations = [];

    /** @param {ts.Node | number} at */
    const refuse = (at, rule, message) => {
        const start = typeof at === 'number' ? at : at.getStart(file);
        const { line, character } = file.getLineAndCharacterOfPosition(start);
        const found =
            typeof at === 'number' ? null : at.getText(file).slice(0, 200);
        violations.push({
            path: `${line + 1}:${character + 1}`,
            rule,
            message,
            found,
        });
    };

    for (const problem of program.getSyntacticDiagnostics(file)) {
        refuse(
            problem.start ?? 0,
            'syntax',
            ts.flattenDiagnosticMessageText(problem.messageText, ' '),
        );
    }

    if (violations.length > 0) {
        return violations;
    }

    for (const { index } of file.text.matchAll(/@jsx/gi)) {
        refuse(
            index,
            'import',
            'A comment must not choose another JSX runtime.',
        );
    }

    for (const { index } of file.text.matchAll(
        /@ts-(ignore|nocheck|expect-error)/gi,
    )) {
        refuse(index, 'syntax', 'A comment must not turn off the type check.');
    }

    /** What the component uses of other modules: the module of each name. */
    const used = new Map();

    ts.forEachChild(file, visit);
    actions();

    return violations;

    /** What a press does is data that PHP checks, and it knows only what block.json says of it. */
    function actions() {
        const { props, actions } = block;

        if (
            used.has('ActionButton') &&
            !Object.values(props.properties).some(
                ({ role }) => role === 'action',
            )
        ) {
            refuse(
                0,
                'role',
                'ActionButton runs the prop with the role "action", and block.json has none: without the role nobody checks what it does. Copy the prop "action" of core/button.',
            );
        }

        if (used.has('useTarget') && !actions) {
            refuse(
                0,
                'action',
                'The component calls useTarget, so its block.json lists in "actions" what it can do.',
            );
        }

        if (
            actions &&
            !used.has('useTarget') &&
            ![...used.values()].some(isTarget)
        ) {
            refuse(
                0,
                'action',
                'block.json lists "actions", and nothing runs them. Call useTarget from "@/blocks/actions", use a component of the interface that does, or remove "actions".',
            );
        }
    }

    /** The declaration in this file of what a name stands for, unless it exists only as a type. */
    function declarations(id) {
        const symbol = ts.isShorthandPropertyAssignment(id.parent)
            ? checker.getShorthandAssignmentValueSymbol(id.parent)
            : ts.isExportSpecifier(id.parent)
              ? checker.getExportSpecifierLocalTargetSymbol(id.parent)
              : checker.getSymbolAtLocation(id);

        return (symbol?.declarations ?? []).filter(
            (node) =>
                node.getSourceFile() === file &&
                !ts.isTypeAliasDeclaration(node) &&
                !ts.isInterfaceDeclaration(node),
        );
    }

    /** The declaration in this file of what a name stands for, unless it exists only as a type. */
    function declaration(id) {
        const found = declarations(id);
        const [node] = found;

        return found.length !== 1 ||
            ((ts.isImportSpecifier(node) || ts.isImportClause(node)) &&
                ts.isTypeOnlyImportDeclaration(node))
            ? undefined
            : node;
    }

    /**
     * Every expression that can give this one its value, followed through what is written in the file: constants, choices,
     * constant objects and functions with one expression. What cannot be followed, such as a prop, stands for itself.
     */
    function values(expression, budget = { left: 500 }) {
        const node = ts.skipOuterExpressions(expression);
        const follow = (next) => values(next, budget);

        if (budget.left-- <= 0) {
            return [node];
        }

        if (ts.isConditionalExpression(node)) {
            return [...follow(node.whenTrue), ...follow(node.whenFalse)];
        }

        if (ts.isBinaryExpression(node)) {
            const operator = node.operatorToken.kind;

            // What "&&" gives without its right side is falsy.
            return operator === K.AmpersandAmpersandToken
                ? follow(node.right)
                : operator === K.BarBarToken ||
                    operator === K.QuestionQuestionToken
                  ? [...follow(node.left), ...follow(node.right)]
                  : [node];
        }

        if (ts.isIdentifier(node)) {
            const source = declaration(node);

            if (source && ts.isVariableDeclaration(source)) {
                return source.initializer && isConst(source)
                    ? follow(source.initializer)
                    : [node];
            }

            // const { name } = object
            if (
                source &&
                ts.isBindingElement(source) &&
                ts.isObjectBindingPattern(source.parent) &&
                ts.isVariableDeclaration(source.parent.parent) &&
                isConst(source.parent.parent) &&
                source.parent.parent.initializer &&
                !source.dotDotDotToken &&
                !source.initializer
            ) {
                const name = nameOf(source.propertyName ?? source.name);

                return (
                    member(source.parent.parent.initializer, name, budget) ?? [
                        node,
                    ]
                );
            }

            return source &&
                (ts.isImportSpecifier(source) ||
                    ts.isFunctionDeclaration(source))
                ? [source]
                : [node];
        }

        if (ts.isPropertyAccessExpression(node)) {
            return member(node.expression, node.name.text, budget) ?? [node];
        }

        if (isCallTo(node, 'own', budget)) {
            return member(node.arguments[0], undefined, budget) ?? [node];
        }

        if (ts.isCallExpression(node)) {
            const called = follow(node.expression);

            return called.every(
                (fn) => ts.isArrowFunction(fn) && !ts.isBlock(fn.body),
            )
                ? called.flatMap((fn) => follow(fn.body))
                : [node];
        }

        return [node];
    }

    /** The values of one property of a constant object, or of all of them when the name is not known. */
    function member(expression, name, budget) {
        const objects = values(expression, budget);

        const named = (property) =>
            name === undefined || nameOf(property.name) === name;

        // An object without the name would give what it inherits.
        if (
            !objects.every(
                (object) =>
                    isClosed(object) &&
                    (name === undefined || object.properties.some(named)),
            )
        ) {
            return undefined;
        }

        const found = objects
            .flatMap((object) => [...object.properties])
            .filter(named);

        return found.length === 0
            ? undefined
            : found.flatMap((property) =>
                  values(property.initializer ?? property.name, budget),
              );
    }

    function handler(node, value, allowed, message) {
        for (const fn of values(value)) {
            if (isNothing(fn)) {
                continue;
            }

            if (!ts.isFunctionLike(fn)) {
                refuse(node, 'prop', message);
                continue;
            }

            for (const parameter of fn.parameters) {
                if (
                    !ts.isIdentifier(parameter.name) ||
                    parameter.dotDotDotToken
                ) {
                    refuse(parameter, 'prop', message);
                } else {
                    eachUse(parameter, (use) => {
                        if (!allowed.test(pathFrom(use, allowed))) {
                            refuse(use.parent, 'prop', message);
                        }
                    });
                }
            }
        }
    }

    function eachUse(parameter, use) {
        const walk = (node) => {
            if (isType(node)) {
                return;
            }

            if (
                ts.isIdentifier(node) &&
                node !== parameter.name &&
                isReference(node) &&
                declaration(node) === parameter
            ) {
                use(node);
            }

            ts.forEachChild(node, walk);
        };
        ts.forEachChild(parameter.parent, walk);
    }

    function address(node, value, frame) {
        for (const url of values(value)) {
            const start = ts.isTemplateExpression(url)
                ? // Ends the start of the address, so that "https://" and a hole is not a site.
                  `${url.head.text}\0`
                : ts.isStringLiteralLike(url)
                  ? url.text
                  : undefined;

            if (
                isNothing(url) ||
                (start !== undefined &&
                    (frame ? fixedSite : fixedUrl).test(start)) ||
                (!frame && isCallTo(url, 'safeUrl'))
            ) {
                continue;
            }

            refuse(
                node,
                'url',
                frame
                    ? 'The site of an iframe is written in the code: src={`https://player.example.com/${id}`}.'
                    : 'Pass an address from a prop through safeUrl from "@/lib/safe-url", or write its start in the code: "https://site/", "/path", "#id", "mailto:" or "tel:".',
            );

            return;
        }
    }

    function element(node) {
        const { tagName: tag, attributes } = node;
        const tags =
            ts.isIdentifier(tag) && /^[a-z]/.test(tag.text)
                ? [tag.text]
                : values(tag);
        let native = false;
        let frame = false;
        let imported;

        for (const target of tags) {
            const name =
                typeof target === 'string'
                    ? target
                    : ts.isStringLiteralLike(target)
                      ? target.text
                      : isHeading(target)
                        ? 'h1'
                        : undefined;

            if (name !== undefined) {
                native = true;
                frame ||= name === 'iframe';

                if (!elements.has(name)) {
                    refuse(
                        tag,
                        'element',
                        name === 'img'
                            ? 'Show an image with BlockImage from "@/lib/block-image", which loads it at the right size.'
                            : name === 'form'
                              ? 'Send data with BlockForm from "@/lib/block-form".'
                              : `<${name}> is not an element a block may show.`,
                    );
                }
            } else if (ts.isImportSpecifier(target)) {
                imported = (target.propertyName ?? target.name).text;
            } else if (!ts.isFunctionLike(target)) {
                refuse(
                    tag,
                    'element',
                    'The element is not known from the code. Use a tag, an imported component or a component of this file, chosen from a constant if needed.',
                );
            }
        }

        // What a component of this file does with its props is checked where it uses them.
        if (!native && !imported) {
            return;
        }

        const blockForm = imported === 'BlockForm';
        const prop = (name, at, value) => {
            if (blockForm && name === 'action') {
                if (
                    !value ||
                    !ts.isStringLiteral(value) ||
                    !/^\/[\w-][\w./-]*$/.test(value.text)
                ) {
                    refuse(
                        at,
                        'prop',
                        'Write BlockForm as <BlockForm action="/path">, with the path of a route of this site as plain text: never a prop, an expression or another site.',
                    );
                }
            } else if (refusedProps.test(name)) {
                refuse(
                    at,
                    'prop',
                    `"${name}" is not allowed. Send data with BlockForm from "@/lib/block-form", and show an image with BlockImage from "@/lib/block-image".`,
                );
            } else if (otherSpelling.test(name) && !addresses.test(name)) {
                refuse(
                    at,
                    'url',
                    `Write "${name}" as React does: href, src, xlinkHref.`,
                );
            } else if (!value) {
                // <button disabled>
            } else if (/^(form)?target$/i.test(name)) {
                if (
                    !values(value).every(
                        (target) =>
                            isNothing(target) ||
                            (ts.isStringLiteralLike(target) &&
                                targets.test(target.text)),
                    )
                ) {
                    refuse(
                        at,
                        'prop',
                        'A link opens in "_blank", "_self", "_parent" or "_top", written in the code: another name could be the one of an iframe.',
                    );
                }
            } else if (name === 'ref') {
                handler(
                    at,
                    value,
                    /^focus$/,
                    'A ref can only move the focus: ref={(element) => element?.focus()}.',
                );
            } else if (/^on/i.test(name) && !valueHandlers.test(name)) {
                handler(
                    at,
                    value,
                    eventMembers,
                    'A handler is a function written in this file that takes from the event only preventDefault, stopPropagation, the key, clientX, clientY and pointerType, or the value, checked and open of its target: onChange={(event) => setText(event.currentTarget.value)}.',
                );
            } else if (
                addresses.test(name) &&
                // An image never runs code, whatever its address, and its credit only looks it up.
                imported !== 'BlockImage' &&
                imported !== 'ImageCredit'
            ) {
                address(at, value, frame);
            }
        };

        if (
            blockForm &&
            !attributes.properties.some(
                (attribute) =>
                    ts.isJsxAttribute(attribute) &&
                    attribute.name.text === 'action',
            )
        ) {
            refuse(tag, 'prop', 'BlockForm needs an action.');
        }

        // Without its own, an iframe takes the one of a parent with "asChild".
        if (
            frame &&
            !attributes.properties.some(
                (attribute) =>
                    ts.isJsxAttribute(attribute) &&
                    attribute.name.text === 'src',
            )
        ) {
            refuse(tag, 'url', 'Write the src of the iframe on its tag.');
        }

        for (const attribute of attributes.properties) {
            if (ts.isJsxAttribute(attribute)) {
                const { initializer } = attribute;
                prop(
                    attribute.name.text,
                    attribute,
                    initializer && ts.isJsxExpression(initializer)
                        ? initializer.expression
                        : initializer,
                );

                continue;
            }

            const objects = values(attribute.expression);

            if (native || blockForm || !objects.every(isClosed)) {
                refuse(
                    attribute,
                    'prop',
                    'Write the props one by one. Only a component of the interface takes a spread, of an object written in this file.',
                );

                continue;
            }

            for (const property of objects.flatMap((object) => [
                ...object.properties,
            ])) {
                prop(
                    nameOf(property.name),
                    attribute,
                    property.initializer ?? property.name,
                );
            }
        }
    }

    function imports(node) {
        const module = node.moduleSpecifier.text;
        const [, names, listed] =
            modules.find(([pattern]) => pattern.test(module)) ?? [];

        if (!names) {
            refuse(
                node,
                'import',
                `"${module}" is not allowed. A block may import only react, lucide-react, clsx, class-variance-authority, @/components/ui/ with ${uiComponents.join(', ')}, @/blocks/actions, @/blocks/canvas, @/blocks/movement, @/lib/utils, @/lib/block-form, @/lib/block-image, @/lib/block-text, @/lib/consent, @/lib/measure, @/lib/own, @/lib/safe-url and @/lib/use-now.`,
            );

            return;
        }

        const clause = node.importClause;

        if (clause?.isTypeOnly) {
            return;
        }

        const bindings = clause?.namedBindings;
        const imported = [
            ...(clause?.name ? ['default'] : []),
            ...(bindings && ts.isNamespaceImport(bindings) ? ['*'] : []),
            ...(bindings && ts.isNamedImports(bindings)
                ? bindings.elements
                      .filter((specifier) => !specifier.isTypeOnly)
                      .map(
                          ({ propertyName, name }) =>
                              (propertyName ?? name).text,
                      )
                : []),
        ];

        if (!clause || imported.some((name) => !names.test(name))) {
            refuse(
                node,
                'import',
                `From "${module}" a block may import only ${listed}, by name. For a type, use "import type".`,
            );
        }
    }

    function identifier(node) {
        if (!isReference(node)) {
            return;
        }

        const source = declaration(node);

        if (source && ts.isImportSpecifier(source)) {
            used.set(
                (source.propertyName ?? source.name).text,
                source.parent.parent.parent.moduleSpecifier.text,
            );
        }

        // Declared twice, a name would pass for the global of the same name.
        if (declarations(node).length > 1) {
            refuse(
                node,
                'global',
                `"${node.text}" is declared more than once in this file. Declare it once.`,
            );
        } else if (!source) {
            const parent = node.parent;

            if (
                !globals.has(node.text) &&
                // Error.captureStackTrace writes to any object, so only the constructor is allowed.
                !(
                    node.text === 'Error' &&
                    ts.isNewExpression(parent) &&
                    parent.expression === node
                ) &&
                !(
                    ts.isPropertyAccessExpression(parent) &&
                    globalMembers.test(`${node.text}.${parent.name.text}`)
                )
            ) {
                refuse(
                    node,
                    'global',
                    `"${node.text}" is not declared in this file. A block renders its props: it does not reach the page, the network, the storage or the timers of the browser.${timers.test(node.text) ? ' Use Canvas from "@/blocks/canvas" for a drawing over time, and useNow from "@/lib/use-now" for a clock.' : ''}`,
                );
            } else if (
                node.text === 'Array' &&
                !isCalled(node) &&
                !(ts.isPropertyAccessExpression(parent) && isCalled(parent))
            ) {
                // Given away, Array.of and Array.from write to what they are called on.
                refuse(
                    node,
                    'member',
                    'Call Array or one of its functions directly: Array.from(list), new Array(3).',
                );
            }
        } else if (
            ts.isImportSpecifier(source) &&
            /^[A-Z]/.test((source.propertyName ?? source.name).text) &&
            // An icon is an object, so nothing can call it with props that were not checked.
            source.parent.parent.parent.moduleSpecifier.text !==
                'lucide-react' &&
            !isTag(node)
        ) {
            refuse(
                node,
                'element',
                `Use ${node.text} only as <${node.text}>, where its props can be checked.`,
            );
        } else if (
            ts.isImportSpecifier(source) &&
            (source.propertyName ?? source.name).text === 'own' &&
            !(
                ts.isCallExpression(node.parent) &&
                node.parent.expression === node &&
                node.parent.arguments.length > 0 &&
                values(node.parent.arguments[0]).every(isClosed)
            )
        ) {
            refuse(
                node.parent,
                'member',
                'Call own directly, on a constant object written in this file: own(sizes, size).',
            );
        } else if (
            ts.isImportSpecifier(source) &&
            (source.propertyName ?? source.name).text === 'useTarget' &&
            !isTargetCall(node.parent, node)
        ) {
            refuse(
                node.parent,
                'action',
                'useTarget takes one function, which gets what a press asks for as a word, one of "actions" in block.json, and then the number of "show": useTarget((what) => setFirst(what === \'next\' ? first + 1 : first - 1)). What opens also says so: useTarget((what) => setOpen(what === \'open\'), { isOpen: open }).',
            );
        }
    }

    function visit(node) {
        // Types leave nothing in the code that runs, and a closing tag repeats the opening one.
        if (
            isType(node) ||
            ts.isJsxClosingElement(node) ||
            ts.isTypeAliasDeclaration(node) ||
            ts.isInterfaceDeclaration(node) ||
            ts.isTypeParameterDeclaration(node)
        ) {
            return;
        }

        if (ts.isImportDeclaration(node)) {
            imports(node);

            return;
        }

        if (
            !nodes.has(node.kind) &&
            !(
                node.kind >= K.FirstPunctuation &&
                node.kind <= K.LastPunctuation
            ) &&
            node.kind !== K.EndOfFileToken
        ) {
            refuse(
                node,
                'syntax',
                node.kind === K.ImportKeyword
                    ? 'Import statically, at the top of the file. For a type, use "import type".'
                    : `A block does not use this syntax (${K[node.kind]}).`,
            );

            return;
        }

        if (ts.isExportDeclaration(node) && node.moduleSpecifier) {
            refuse(node, 'import', 'A block does not export another module.');

            return;
        }

        if (ts.isFunctionDeclaration(node) && !node.body) {
            refuse(node, 'syntax', 'A function needs a body.');
        }

        // With these two a name can stand for something else than TypeScript, and so these rules, think.
        if (ts.isFunctionDeclaration(node) && node.parent !== file) {
            refuse(
                node,
                'syntax',
                'Declare the function at the top level of the file, or as a constant: const submit = () => {}.',
            );
        } else if (
            ts.isVariableDeclarationList(node) &&
            !(node.flags & ts.NodeFlags.BlockScoped)
        ) {
            refuse(node, 'syntax', 'Declare with const or let, not with var.');
        }

        if (isName(node) && members.test(node.text)) {
            refuse(
                node,
                'member',
                `"${node.text}" leads to raw HTML, to the page or to running code. Render text and elements instead.`,
            );
        } else if (isName(node) && isUnsafeRead(node)) {
            refuse(
                node,
                'member',
                `"${node.text}" cannot be read from a value that is not a constant object of this file, or without calling it: it could give out a component, or change an object, unchecked. Give the prop another name.`,
            );
        } else if (ts.isIdentifier(node)) {
            identifier(node);
        } else if (ts.isElementAccessExpression(node)) {
            if (!ts.isNumericLiteral(node.argumentExpression)) {
                refuse(
                    node,
                    'member',
                    'A computed name can read what every object inherits. Read a constant object of this file with own(sizes, size) from "@/lib/own", and an array with .at(index).',
                );
            }
        } else if (
            ts.isPropertyAccessExpression(node) &&
            ts.isIdentifier(node.expression) &&
            node.expression.text === 'Object' &&
            /^(entries|values)$/.test(node.name.text)
        ) {
            const call = node.parent;

            if (
                !ts.isCallExpression(call) ||
                call.expression !== node ||
                !call.arguments.every((argument) =>
                    values(argument).every(isClosed),
                )
            ) {
                refuse(
                    node,
                    'member',
                    'Object.entries and Object.values read only a constant object written in this file.',
                );
            }
        } else if (ts.isSpreadAssignment(node)) {
            if (!values(node.expression).every(isClosed)) {
                refuse(
                    node,
                    'syntax',
                    'Only an object written in this file can be copied into another.',
                );
            }
        } else if (isWrite(node)) {
            const target = node.left ?? node.operand;
            const source = ts.isIdentifier(target) && declaration(target);

            if (!source || ts.isFunctionDeclaration(source)) {
                refuse(
                    node,
                    'member',
                    'A block changes only its own variables, never an object or an element.',
                );
            }
        } else if (
            ts.isForOfStatement(node) &&
            !ts.isVariableDeclarationList(node.initializer)
        ) {
            refuse(node, 'syntax', 'Declare the variable in the loop.');
        } else if (
            ts.isJsxOpeningElement(node) ||
            ts.isJsxSelfClosingElement(node)
        ) {
            element(node);
        }

        ts.forEachChild(node, visit);
    }

    function isUnsafeRead(node) {
        const { parent } = node;
        const read =
            ts.isPropertyAccessExpression(parent) && parent.name === node;
        const taken =
            ts.isBindingElement(parent) &&
            ts.isObjectBindingPattern(parent.parent) &&
            (parent.propertyName ?? parent.name) === node;

        if (mutators.test(node.text)) {
            return (
                taken ||
                (read &&
                    !(
                        ts.isCallExpression(parent.parent) &&
                        parent.parent.expression === parent
                    ))
            );
        }

        return (
            componentMembers.test(node.text) &&
            (taken || (read && !values(parent.expression).every(isClosed)))
        );
    }

    /** One the browser cannot run anything from: `h${level}`. No element that starts with "h" loads or runs anything. */
    function isHeading(node) {
        return (
            ts.isTemplateExpression(node) &&
            node.head.text === 'h' &&
            node.templateSpans.length === 1 &&
            node.templateSpans[0].literal.text === ''
        );
    }

    function isNothing(node) {
        return (
            node.kind === K.NullKeyword ||
            node.kind === K.FalseKeyword ||
            (ts.isIdentifier(node) &&
                node.text === 'undefined' &&
                !declaration(node))
        );
    }

    /** Anything else would fail in the browser at the first press, and no check before it would say so. */
    function isTargetCall(call, name) {
        return (
            ts.isCallExpression(call) &&
            call.expression === name &&
            [1, 2].includes(call.arguments.length) &&
            values(call.arguments[0]).every(ts.isFunctionLike) &&
            (call.arguments.length === 1 ||
                values(call.arguments[1]).every(
                    (state) =>
                        isClosed(state) &&
                        state.properties.every(({ name }) =>
                            /^(isOpen|controls)$/.test(nameOf(name)),
                        ),
                ))
        );
    }

    function isCallTo(node, name, budget) {
        return (
            ts.isCallExpression(node) &&
            values(node.expression, budget).every(
                (called) =>
                    ts.isImportSpecifier(called) &&
                    (called.propertyName ?? called.name).text === name,
            )
        );
    }
}

const isTarget = (module) =>
    targetComponents.some((name) => module === `@/components/ui/${name}`);

/** TypeScript counts "fetch<string>" among the types, but it is a value. */
function isType(node) {
    return ts.isTypeNode(node) && !ts.isExpressionWithTypeArguments(node);
}

/** An object whose names are all known. */
function isClosed(node) {
    return (
        ts.isObjectLiteralExpression(node) &&
        node.properties.every(
            (property) =>
                ts.isShorthandPropertyAssignment(property) ||
                (ts.isPropertyAssignment(property) &&
                    nameOf(property.name) !== undefined),
        )
    );
}

function isConst(node) {
    return (
        (ts.getCombinedNodeFlags(node) & ts.NodeFlags.BlockScoped) ===
        ts.NodeFlags.Const
    );
}

function nameOf(name) {
    return ts.isIdentifier(name) ||
        ts.isStringLiteralLike(name) ||
        ts.isNumericLiteral(name)
        ? name.text
        : undefined;
}

/** A name in the code, or a text used as one. */
function isName(node) {
    return (
        ts.isIdentifier(node) ||
        (ts.isStringLiteralLike(node) &&
            (node.parent.name === node ||
                node.parent.propertyName === node ||
                node.parent.argumentExpression === node))
    );
}

/** Whether an identifier reads or writes a variable, and does not only name a member or a declaration. */
function isReference(node) {
    const { parent } = node;

    if (ts.isShorthandPropertyAssignment(parent)) {
        return true;
    }

    if (ts.isExportSpecifier(parent)) {
        return (parent.propertyName ?? parent.name) === node;
    }

    return (
        parent.name !== node &&
        parent.propertyName !== node &&
        !(isTag(node) && /^[a-z]/.test(node.text))
    );
}

function isTag(node) {
    return (
        (ts.isJsxOpeningLikeElement(node.parent) ||
            ts.isJsxClosingElement(node.parent)) &&
        node.parent.tagName === node
    );
}

function isCalled(node) {
    return (
        (ts.isCallExpression(node.parent) || ts.isNewExpression(node.parent)) &&
        node.parent.expression === node
    );
}

function isWrite(node) {
    return (
        (ts.isBinaryExpression(node) &&
            node.operatorToken.kind >= K.FirstAssignment &&
            node.operatorToken.kind <= K.LastAssignment) ||
        ((ts.isPrefixUnaryExpression(node) ||
            ts.isPostfixUnaryExpression(node)) &&
            [K.PlusPlusToken, K.MinusMinusToken].includes(node.operator))
    );
}

/** The members read from a variable, up to the first ones that are allowed: "currentTarget.value". */
function pathFrom(use, allowed) {
    const names = [];
    let node = use;

    while (
        ts.isPropertyAccessExpression(node.parent) &&
        node.parent.expression === node &&
        !allowed.test(names.join('.'))
    ) {
        node = node.parent;
        names.push(node.name.text);
    }

    return names.join('.');
}
