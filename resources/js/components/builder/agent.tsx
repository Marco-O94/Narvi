import { Link } from '@inertiajs/react';
import { Bot } from 'lucide-react';
import { useContext, useState } from 'react';
import { Popover, PopoverTitle } from '@/components/builder/popover';
import { LanguageContext, useRoot } from '@/components/builder/root';
import type { SitePart, StoredPage } from '@/components/builder/save';
import { CopyField } from '@/components/copy-field';
import { FieldRow } from '@/components/field-row';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { ai } from '@/routes/admin';
import { t, tx } from '@/lib/t';

/** How to have an agent change this page, header, footer or template. Nothing runs here: the agent is one of the user, over MCP. */
export function AskAgent({
    page,
    template,
}: {
    /** Null for a part of the site, and for a page that was never saved, which an agent cannot find. */
    page: StoredPage | null;
    template?: SitePart['template'];
}) {
    const root = useRoot();
    const language = useContext(LanguageContext);
    const isNew = root === 'page' && !page && !template;
    // It stays while this is closed, to look at the page and go on.
    const [wish, setWish] = useState('');
    const start = page
        ? t('On my Narvi site, change the page at :path (id :id):', {
              path: page.path,
              id: page.id,
          })
        : template
          ? t(
                'On my Narvi site, change the template of pages :name (“templates” of save_site):',
                { name: `${template.module}/${template.name}` },
            )
          : language
            ? t(
                  root === 'header'
                      ? 'On my Narvi site, change the header that every page in :language shows:'
                      : 'On my Narvi site, change the footer that every page in :language shows:',
                  { language },
              )
            : t(
                  root === 'header'
                      ? 'On my Narvi site, change the header that every page shows:'
                      : 'On my Narvi site, change the footer that every page shows:',
              );

    return (
        <Popover
            className="w-140 space-y-3"
            trigger={
                <Button
                    variant="ghost"
                    size="sm"
                    title={t('Ask an agent')}
                    className="aria-expanded:bg-accent max-[90rem]:has-[>svg]:px-2 max-md:hidden"
                >
                    <Bot aria-hidden="true" />
                    <span className="max-[90rem]:sr-only">
                        {t('Ask an agent')}
                    </span>
                </Button>
            }
        >
            <PopoverTitle>{t('Ask an agent')}</PopoverTitle>
            {isNew ? (
                <p>
                    {t(
                        'Save the page first: an agent cannot find one that was never saved.',
                    )}
                </p>
            ) : (
                <>
                    <FieldRow
                        id="agent-wish"
                        label={t('What do you want to change?')}
                    >
                        {(control) => (
                            <Textarea
                                {...control}
                                placeholder={t(
                                    'Make the title shorter and add our opening hours under it',
                                )}
                                value={wish}
                                onChange={(event) =>
                                    setWish(event.target.value)
                                }
                            />
                        )}
                    </FieldRow>
                    <CopyField
                        kind="text"
                        label={t('Paste this to your agent')}
                        value={`${start} ${wish.trim()}`.trim()}
                    />
                    {!page && (
                        <p>
                            {tx(
                                'The token of the agent needs the :scope scope.',
                                { scope: <code>admin</code> },
                            )}
                        </p>
                    )}
                    <p className="text-muted-foreground">
                        {t(
                            'Save your changes first: the agent sees only what is saved. If it saves before you, your save is refused.',
                        )}
                    </p>
                </>
            )}
            <Button variant="outline" size="sm" asChild>
                <Link href={ai()}>{t('How to connect an agent')}</Link>
            </Button>
        </Popover>
    );
}
