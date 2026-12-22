import * as React from "react"

import { cn } from "@/lib/utils"

function Switch({
  className,
  checked,
  onCheckedChange,
  ...props
}: Omit<React.ComponentProps<"button">, "children" | "onClick"> & {
  checked: boolean
  onCheckedChange: (checked: boolean) => void
}) {
  return (
    <button
      type="button"
      role="switch"
      data-slot="switch"
      aria-checked={checked}
      onClick={() => onCheckedChange(!checked)}
      className={cn(
        "peer bg-input aria-checked:bg-primary focus-visible:ring-ring/50 group relative inline-flex h-5 w-9 shrink-0 items-center rounded-full p-0.5 transition-colors outline-none after:absolute after:-inset-2.5 focus-visible:ring-[3px] aria-disabled:pointer-events-none aria-disabled:opacity-50",
        className
      )}
      {...props}
    >
      {/* Dark on orange: a white one would not stand out in the light theme. */}
      <span className="bg-card group-aria-checked:bg-primary-foreground size-4 rounded-full transition-[translate,background-color] group-aria-checked:translate-x-4" />
    </button>
  )
}

export { Switch }
