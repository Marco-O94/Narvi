// Run by `php artisan narvi:verify` with the components to check. It prints what the source rules refuse, as JSON.
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { checkSource } from './source-rules.mjs';

const read = (path) => readFileSync(path, 'utf8');

process.stdout.write(
    JSON.stringify(
        process.argv
            .slice(2)
            .flatMap((file) =>
                checkSource(
                    read(file),
                    JSON.parse(read(join(file, '../block.json'))),
                ).map((violation) => ({ file, ...violation })),
            ),
    ),
);
