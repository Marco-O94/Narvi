import { createContext, useContext, useId } from 'react';
import type { Action, What } from '@/blocks/actions';
import type { PropSchema } from '@/components/blocks/schema';
import { FieldRow } from '@/components/field-row';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { msg, t } from '@/lib/t';

/** A block that a press on another one can act on. */
export type ActionTarget = {
    id: string;
    /** What it is and what it says: "Dialog: How to measure". */
    name: string;
    actions: What[];
    /** What each of its tabs or slides says, for "show". */
    items: string[];
};

/** Those of the page that is open, as it is now. None where a block is alone. */
export const ActionTargetsContext = createContext<ActionTarget[]>([]);

const words: Record<Exclude<What, 'show'>, string> = {
    open: msg('Open it'),
    close: msg('Close it'),
    toggle: msg('Open it, or close it when it is open'),
    next: msg('Show the next one'),
    previous: msg('Show the one before'),
};

type Props = {
    label: string;
    hint?: string;
    error?: string;
    schema: PropSchema;
    value: unknown;
    onChange: (action: Action | undefined) => void;
};

/** What a press does to other blocks, one after the other. */
export function ActionInput(props: Props) {
    const { schema, value, onChange } = props;
    const action = value as Action | undefined;
    const more = schema.properties?.next;
    const steps = action?.next ?? [];

    return (
        <div className="space-y-4">
            <Step
                {...props}
                onChange={(first) =>
                    onChange(
                        first && {
                            ...first,
                            ...(steps.length > 0 && { next: steps }),
                        },
                    )
                }
            />
            {action &&
                more?.items &&
                // One more than there are, up to what the schema takes.
                [...steps, undefined]
                    .slice(0, more.maxItems)
                    .map((step, index) => (
                        <Step
                            // eslint-disable-next-line react/no-array-index-key
                            key={index}
                            label={t('Then')}
                            schema={more.items!}
                            value={step}
                            onChange={(changed) => {
                                const { next: _, ...first } = action;
                                const next = steps.toSpliced(
                                    index,
                                    1,
                                    ...(changed ? [changed] : []),
                                );
                                onChange({
                                    ...first,
                                    ...(next.length > 0 && { next }),
                                });
                            }}
                        />
                    ))}
        </div>
    );
}

/** Which block, by what it says, and then what it does. Nobody has to know an id. */
function Step({ label, hint, error, schema, value, onChange }: Props) {
    const id = useId();
    const action = value as Partial<Action> | undefined;
    const all = useContext(ActionTargetsContext);
    const can = schema.properties?.do?.enum ?? [];
    const choicesOf = ({ id: target, actions, items }: ActionTarget) =>
        actions
            .filter((what) => can.includes(what))
            .flatMap((what): { name: string; action: Action }[] =>
                what === 'show'
                    ? items.map((item, at) => ({
                          name: t('Show :item', { item: item || at + 1 }),
                          action: { do: what, target, index: at + 1 },
                      }))
                    : [{ name: t(words[what]), action: { do: what, target } }],
            );
    const targets = all.filter((target) => choicesOf(target).length > 0);
    const at = targets.findIndex((target) => target.id === action?.target);
    const choices = at < 0 ? [] : choicesOf(targets[at]);
    const chosen = choices.findIndex(
        ({ action: { do: what, index } }) =>
            what === action?.do && index === action.index,
    );

    return (
        <div className="space-y-4">
            <Choice
                id={`${id}-target`}
                label={label}
                hint={
                    targets.length === 0
                        ? t(
                              'There is nothing to act on yet: add a dialog, tabs or a carousel first.',
                          )
                        : hint
                }
                error={at < 0 ? error : undefined}
                names={[t('Not set'), ...targets.map(({ name }) => name)]}
                // Its block may be gone.
                chosen={action ? at + 1 || -1 : 0}
                onChoose={(index) =>
                    onChange(
                        index === 0
                            ? undefined
                            : choicesOf(targets[index - 1])[0].action,
                    )
                }
            />
            {at >= 0 && (
                <Choice
                    id={`${id}-do`}
                    label={t('What the press does')}
                    error={error}
                    names={choices.map(({ name }) => name)}
                    chosen={chosen}
                    onChoose={(index) => onChange(choices[index].action)}
                />
            )}
        </div>
    );
}

const Choice = ({
    names,
    chosen,
    onChoose,
    ...row
}: {
    id: string;
    label: string;
    hint?: string;
    error?: string;
    names: string[];
    chosen: number;
    onChoose: (index: number) => void;
}) => (
    <FieldRow {...row}>
        {({ id, 'aria-invalid': invalid, 'aria-describedby': described }) => (
            <Select
                value={chosen < 0 ? '' : String(chosen)}
                onValueChange={(index) => onChoose(Number(index))}
            >
                <SelectTrigger
                    id={id}
                    aria-invalid={invalid}
                    aria-describedby={described}
                    className="w-full"
                >
                    <SelectValue placeholder={t('Choose')} />
                </SelectTrigger>
                <SelectContent avoidCollisions>
                    {names.map((name, index) => (
                        // Two blocks can say the same.
                        // eslint-disable-next-line react/no-array-index-key
                        <SelectItem key={index} value={String(index)}>
                            {name}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        )}
    </FieldRow>
);
