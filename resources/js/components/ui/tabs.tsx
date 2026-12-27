import * as React from "react"

import { useTarget } from "@/blocks/actions"
import { cn } from "@/lib/utils"

/** One panel for each tab, with the child in the same place. The children left over are in the last panel, so none is lost. */
function Tabs({
  label,
  tabs,
  listClassName,
  children,
}: {
  label: string
  tabs: React.ReactNode[]
  listClassName?: string
  children?: React.ReactNode
}) {
  const id = React.useId()
  const buttons = React.useRef<(HTMLButtonElement | null)[]>([])
  const [chosen, setChosen] = React.useState(0)
  const [said, setSaid] = React.useState("")
  const last = tabs.length - 1
  const selected = Math.min(chosen, last)
  const contents = React.Children.toArray(children)

  const after = selected === last ? 0 : selected + 1
  const before = selected === 0 ? last : selected - 1

  const choose = (index: number) => {
    setChosen(index)
    setSaid("")
    buttons.current[index]?.focus()
  }

  useTarget(
    (what, index) => {
      if (what === "show") {
        choose(Math.min(index - 1, last))
      } else {
        const next = what === "next" ? after : before
        setChosen(next)
        // The focus stays on what was pressed, for the next press.
        setSaid(`${next + 1} / ${tabs.length}`)
      }
    },
    { controls: id }
  )

  const onKeyDown = (event: React.KeyboardEvent) => {
    const next = {
      ArrowRight: after,
      ArrowLeft: before,
      Home: 0,
      End: last,
    }[event.key]

    if (next !== undefined) {
      event.preventDefault()
      choose(next)
    }
  }

  return (
    <div id={id} data-slot="tabs">
      <span role="status" className="sr-only">
        {said}
      </span>
      {/* On a narrow page the row scrolls. */}
      <div className="overflow-x-auto">
        <div
          role="tablist"
          aria-label={label}
          onKeyDown={onKeyDown}
          className={cn("flex w-max min-w-full border-b border-current/20", listClassName)}
        >
          {tabs.map((tab, index) => (
            <button
              key={index}
              ref={(button) => {
                buttons.current[index] = button
              }}
              type="button"
              role="tab"
              id={`${id}-tab-${index}`}
              aria-controls={`${id}-panel-${index}`}
              aria-selected={index === selected}
              tabIndex={index === selected ? 0 : -1}
              onClick={() => choose(index)}
              className="min-h-11 cursor-pointer border-b-2 border-transparent px-4 py-2 text-base font-medium whitespace-nowrap text-current/80 transition-colors hover:text-current focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-current aria-selected:border-highlight aria-selected:text-current"
            >
              {tab}
            </button>
          ))}
        </div>
      </div>
      {tabs.map((_, index) => (
        <div
          key={index}
          role="tabpanel"
          id={`${id}-panel-${index}`}
          aria-labelledby={`${id}-tab-${index}`}
          tabIndex={0}
          hidden={index !== selected}
          className="mt-6 flex flex-col gap-[calc(--spacing(5)*var(--density))] rounded-sm *:my-0! focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-current"
        >
          {contents.slice(index, index === last ? undefined : index + 1)}
        </div>
      ))}
    </div>
  )
}

export { Tabs }
