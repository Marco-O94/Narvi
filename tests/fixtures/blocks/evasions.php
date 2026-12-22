<?php

/*
 * Ways to get around the source rules of narvi:verify. Each is written into this component:
 *
 *     1  {head}
 *     2  export default function Evasion({ text }: { text: string }) {
 *     3      {body}
 *     4      return {jsx};
 *     5  }
 *
 * and must be refused with the rule and on the line it names: name => ['rule:line', jsx, body, head].
 */
return [
    // Globals: the network, storage, cookies, running text as code.
    'fetch with a computed name' => ['global:3', '<p />', "const send = globalThis['fe' + 'tch']; send(text);"],
    'fetch through an alias of window' => ['global:3', '<p />', "const w = window; w['fetch'](text);"],
    'fetch destructured from self' => ['global:3', '<p />', 'const { fetch: send } = self; send(text);'],
    'fetch behind a space' => ['global:3', '<p />', 'fetch (text);'],
    'fetch behind a comma' => ['global:3', '<p />', '(0, fetch)(text);'],
    'fetch with a unicode escape' => ['global:3', '<p />', 'f\u0065tch(text);'],
    'fetch behind a type assertion' => ['global:3', '<p />', "(globalThis as any)['fetch'](text);"],
    'fetch after a string that looks like a comment' => ['global:3', '<p />', "const a = '//'; fetch(text);"],
    'fetch between strings that look like a comment' => ['global:3', '<p />', "const a = '/*'; fetch(text); const b = '*/';"],
    'fetch inside a template literal' => ['global:4', "<p>{`\${window['fetch'](text)}`}</p>"],
    'fetch declared as if it were local' => ['syntax:1', '<p />', 'fetch (text);', 'declare const fetch: (url: string) => void;'],
    'fetch named like a type import' => ['global:3', '<p />', 'fetch (text);', "import type { ReactNode as fetch } from 'react';"],
    'XMLHttpRequest from document' => ['global:3', '<p />', "new (document.defaultView as any)['XMLHttp' + 'Request']();"],
    'a constant object changed through Error' => ['global:3', '<p />', 'const TAGS = { a: 1 }; Error.captureStackTrace(TAGS);'],
    'undefined declared twice' => ['global:4', '<a href={undefined}>x</a>', 'var undefined: any = text; var undefined: any;'],
    'WebSocket' => ['global:3', '<p />', "new (self as any)['Web' + 'Socket'](text);"],
    'EventSource' => ['global:3', '<p />', "new (self as any)['Event' + 'Source'](text);"],
    'sendBeacon' => ['global:3', '<p />', "(navigator as any)['send' + 'Beacon'](text);"],
    'localStorage' => ['global:3', '<p />', "(window as any)['local' + 'Storage'].clear();"],
    'indexedDB' => ['global:3', '<p />', "(self as any)['indexed' + 'DB'].open(text);"],
    'cookies' => ['global:3', '<p />', 'const { cookie } = document;'],
    'eval through an alias' => ['global:3', '<p />', 'const run = eval; run(text);'],
    'Function without new' => ['global:3', '<p />', 'Function(text)();'],
    'setTimeout with text' => ['global:3', '<p />', 'setTimeout(text, 0);'],
    'fetch with type arguments' => ['syntax:3', '<p />', 'const send = fetch<string>; send(text);'],
    'Object used to copy an object' => ['global:3', '<p />', 'Object.assign({}, { text });'],

    // Members that lead from any value to Function.
    'constructor' => ['member:3', '<p />', '(() => {}).constructor(text)();'],
    'constructor destructured' => ['member:3', '<p />', 'const { constructor: run } = () => {}; (run as any)(text)();'],
    'constructor with a computed name' => ['member:3', '<p />', "const key = 'constr' + 'uctor'; ([] as any)[key][key](text)();"],
    'a function as the prototype of an object' => ['member:3', '<p />', 'const map: any = { __proto__: () => {} }; map[text](text)();'],
    'a computed name assembled from pieces' => ['member:3', '<p />', "const sizes: any = { a: 'p' }; const size = sizes['to' + 'String'];"],
    'a computed name from a prop' => ['member:4', '<p>{sizes[text]}</p>', "const sizes: any = { a: 'p' };"],
    'a computed name read from a computed name' => ['member:3', '<p />', "const sizes: any = { a: { b: 'p' } }; const size = own(sizes, text)[text];", "import { own } from '@/lib/own';"],
    'the result of a computed name called' => ['member:3', '<p />', "const run: any = { a: () => 'p' }; run[text](text);"],
    'own on what is not a constant object' => ['member:4', "<p>{(own(<Button />, ('ty' + 'pe') as 'type') as any)({ text })}</p>", '', "import { Button } from '@/components/ui/button'; import { own } from '@/lib/own';"],
    'own twice on what is not a constant object' => ['member:3', '<p />', 'const sizes: any = { a: text }; own(own(sizes, text) as any, text);', "import { own } from '@/lib/own';"],
    'own under another name' => ['member:3', '<p />', "const read: any = own; read(<p />, 'ty' + 'pe');", "import { own } from '@/lib/own';"],
    'own with its arguments spread' => ['member:3', '<p />', "const from: any = [<p />, 'ty' + 'pe']; (own as any)(...from);", "import { own } from '@/lib/own';"],
    'an object changed after it was checked' => ['member:3', '<p />', "const tags = { a: 'p' }; tags.a = 'script';"],

    'an object changed by a method of an array' => ['member:3', '<p />', "const tags = { a: 'p' }; ['script'].forEach([].push, tags);"],
    'an object changed by a method that was called on it' => ['member:3', '<p />', "const tags = { a: 'p' }; ([].push as any).call(tags, 'script');"],
    'a form called through its element' => ['member:4', '(<BlockForm action="/a">{() => null}</BlockForm>).type({ action: text })', '', "import { BlockForm } from '@/lib/block-form';"],
    'an icon called through its render function' => ['member:4', "(Check as any).render({ iconNode: [['script', { src: text }]] })", '', "import { Check } from 'lucide-react';"],
    'an icon taken apart' => ['member:4', "(Object.values(Check)[1] as any)({ iconNode: [['script', { src: text }]] })", '', "import { Check } from 'lucide-react';"],

    // Syntax.
    'import() behind a comment' => ['syntax:3', '<p />', 'import /**/ (text);'],
    'import.meta' => ['syntax:3', '<p />', "import.meta.glob('/**');"],
    'an element copied with another type' => ['syntax:4', "{ ...<p />, type: 'script', props: { src: text } } as any"],

    // Imports.
    'an import after another statement' => ['import:1', '<p />', '', "const a = 1; import axios from 'axios';"],
    'a script made with createElement' => ['import:1', "createElement('script', { src: text })", '', "import { createElement } from 'react';"],
    'an iframe made with the default export of react' => ['import:1', "(React as any)['create' + 'Element']('iframe', { src: text })", '', "import React from 'react';"],
    'every export of react' => ['import:1', '<p />', '', "import * as React from 'react';"],
    'an icon made of any element' => ['import:1', '<p />', '', "import { createLucideIcon } from 'lucide-react';"],
    'an allowed directory that holds a module with side effects' => ['import:1', '<p />', '', "import { SidebarProvider } from '@/components/ui/sidebar';"],
    'another JSX runtime' => ['import:1', '<p />', '', '/** @jsxImportSource evil */'],

    // Elements.
    'a script' => ['element:4', '<script src={text} />'],
    'an object' => ['element:4', '<object data={text} />'],
    'an embed' => ['element:4', '<embed src={text} />'],
    'a base' => ['element:4', '<base href={text} />'],
    'a redirect with meta' => ['element:4', '<meta httpEquiv="refresh" content={text} />'],
    'a tag built from text' => ['element:4', '<Tag />', "const Tag: any = 'scr' + 'ipt';"],
    'a tag from a prop' => ['element:4', '<Tag />', "const Tag = text as 'p';"],
    'a tag that one of the objects inherits' => ['element:4', '<Tag />', "const tags: any = { a: { toString: 'p' }, b: {} }; const Tag = own(tags, text).toString;", "import { own } from '@/lib/own';"],
    'a script chosen with own' => ['element:4', '<Tag />', "const Tag: any = own({ a: 'script' }, text as 'a');", "import { own } from '@/lib/own';"],
    'an img in a variable' => ['element:4', '<Tag src={text} />', "const Tag = 'img';"],
    'a form in a variable' => ['element:4', '<Tag />', "const Tag = text ? 'p' : 'form';"],
    'a namespaced script' => ['element:4', '<svg:script />'],

    // Props.
    'raw HTML through a spread with a computed key' => ['prop:4', "<p {...{ ['dangerously' + 'SetInnerHTML']: { __html: text } }} />"],
    'raw HTML through a spread variable' => ['prop:4', '<p {...html} />', 'const html = JSON.parse(text);'],
    'raw HTML through a spread on a component' => ['prop:4', '<Button {...html} />', 'const html = JSON.parse(text);', "import { Button } from '@/components/ui/button';"],
    'raw HTML through a ref' => ['prop:4', "<p ref={(p: any) => { p['inner' + 'HTML'] = text; }} />"],
    'the document through a ref' => ['prop:4', '<p ref={(p) => p?.ownerDocument.write(text)} />'],
    'the window through an event' => ['prop:4', '<button onClick={(event: any) => event.view.open(text)} />'],
    'the window through a named handler' => ['prop:3', '<button onClick={go} />', 'const go = (event: any) => event.nativeEvent.view.open(text);'],
    'an event kept for later' => ['prop:4', '<button onClick={keep} />', 'const [event, keep] = useState<any>();', "import { useState } from 'react';"],
    'a handler as text' => ['prop:4', "<p {...{ onclick: 'alert(1)' }} />"],
    'an icon with another content' => ['prop:4', "<Check iconNode={[['script', { src: text }]]} />", '', "import { Check } from 'lucide-react';"],
    'a form that sends to an address from a prop' => ['prop:4', '<Send action={text as "/"}>{() => null}</Send>', '', 'import { Block\u0046orm as Send } from "@/lib/block-form";'],
    'a form with a spread' => ['prop:4', '<BlockForm action="/a" {...{ action: text }}>{() => null}</BlockForm>', '', "import { BlockForm } from '@/lib/block-form';"],
    'a form called as a function' => ['element:4', 'BlockForm({ action: text as "/", children: () => null })', '', "import { BlockForm } from '@/lib/block-form';"],
    'a button that sends elsewhere' => ['prop:4', '<Button {...{ form\u0041ction: text }} />', '', "import { Button } from '@/components/ui/button';"],

    // Addresses.
    'a link from a prop' => ['url:4', '<a href={text}>x</a>'],
    'a link that runs code' => ['url:4', '<a href="javascript:alert(1)">x</a>'],
    'a link that runs code from a template' => ['url:4', '<a href={`javascript:${text}`}>x</a>'],
    'a link whose site is a prop' => ['url:4', '<a href={`https://${text}`}>x</a>'],
    'a link through a function' => ['url:4', '<a href={to(text)}>x</a>', 'const to = (path: string) => path;'],
    'a link on a component' => ['url:4', '<BreadcrumbLink href={text} />', '', "import { BreadcrumbLink } from '@/components/ui/breadcrumb';"],
    'an iframe of data' => ['url:4', '<iframe src="data:text/html,x" title="x" />'],
    'an iframe from a prop' => ['url:4', '<iframe src={safeUrl(text)} title="x" />', '', "import { safeUrl } from '@/lib/safe-url';"],
    'an svg link' => ['url:4', '<a xlinkHref={text}>x</a>'],

    // Names that JavaScript and TypeScript read in a different way.
    'a tag declared as a function and as a var' => ['syntax:3', '<Tag src={text} />', "function Tag(): any { return null; } var Tag: any = 'script';"],
    'a function declared inside a component' => ['syntax:3', '<Tag />', 'function Tag(): any { return null; }'],
    'a handler declared as a function and as a var' => ['syntax:3', '<button onClick={go}>x</button>', 'function go() {} var go: any = (event: any) => event.view.open(text);'],
    'a tag declared again by a loop' => ['syntax:3', '<Tag src={text} />', "function Tag(): any { return null; } for (var Tag of ['script'] as any) {}"],
    'a tag in a default, before the function of the same name' => ['syntax:1', '<Inner text={text} />', '', "const Tag: any = 'script'; function Inner({ text, shown = <Tag src={text} /> }: any) { function Tag(): any { return null; } return shown; }"],
    'the type check turned off' => ['syntax:1', '<p />', '', '// @ts-nocheck'],
    'the type check turned off for a line' => ['syntax:3', '<p />', "/* @ts-ignore */ const size: number = 'a';"],
    'a tag that calls itself without end' => ['element:4', '<Tag />', 'const Tag: any = f()()()()()()()()()()()()()()()()()()()()()()()()()()()()()()()()()()()()()()()();', 'const f: any = () => f()();'],

    // What a global or React does to an object of the file.
    'a global replaced for the whole page' => ['member:3', '<p />', "String = ((value: any) => 'patched') as any;"],
    'a global counted up' => ['member:3', '<p />', 'Math++;'],
    'undefined replaced' => ['member:3', '<p />', 'undefined = text;'],
    'a constant object changed through Array.of' => ['member:3', '<Tag title={text}>x</Tag>', "['script'].forEach(Array.of as any, function () { return tags; } as any); const Tag = own(tags, 0);", "import { own } from '@/lib/own'; const tags: any = { 0: 'p' };"],
    'a constant object changed through Array.from' => ['member:3', '<p />', "Array.from(['script'], Array.of as any, function () { return tags; });", "const tags: any = { 0: 'p' };"],
    'a function taken out of Array' => ['member:3', '<p />', 'const { of } = Array;'],
    'Array under another name' => ['member:3', '<p />', 'const A = Array;'],
    'a constant object changed by React' => ['member:3', '<div>{at}<Late /></div>', "const at: any = { then: (ok: any) => ok(text), value: 'https://a.example/' }; const Late = () => <iframe title=\"x\" src={at.value} />;"],

    // Attributes that end up on another element, or that the browser reads under another name.
    'an iframe that takes the address of its parent' => ['url:4', '<Button asChild {...{ src: safeUrl(text) }}><iframe title="x" /></Button>', '', "import { Button } from '@/components/ui/button'; import { safeUrl } from '@/lib/safe-url';"],
    'an iframe with a second address in uppercase' => ['url:4', '<Button asChild {...{ SRC: safeUrl(text) }}><iframe title="x" src="https://a.example/" /></Button>', '', "import { Button } from '@/components/ui/button'; import { safeUrl } from '@/lib/safe-url';"],
    'an svg link with a colon' => ['url:4', "<svg><Button asChild {...{ 'xlink:href': text }}><a><text>x</text></a></Button></svg>", '', "import { Button } from '@/components/ui/button';"],
    'a link that opens in an iframe' => ['prop:4', '<><iframe name="f" title="x" src="https://a.example/" /><a target="f" href={safeUrl(text)}>x</a></>', '', "import { safeUrl } from '@/lib/safe-url';"],
    'a link that opens where a prop says' => ['prop:4', '<a target={text} href="/a">x</a>'],
    'a link that sends a request on its own' => ['prop:4', '<a href="/a" attributionsrc={text}>x</a>'],
    'the sidebar in uppercase' => ['import:1', '<SidebarProvider />', '', "import { SidebarProvider } from '@/components/ui/Sidebar';"],
];
