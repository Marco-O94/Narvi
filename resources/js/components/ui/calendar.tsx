import { ChevronDownIcon, ChevronLeftIcon, ChevronRightIcon } from "lucide-react"
import * as React from "react"
import { DayPicker } from "react-day-picker"
import type { ChevronProps, DayButtonProps } from "react-day-picker"

import { Button, buttonVariants } from "@/components/ui/button"
import { cn } from "@/lib/utils"

function Calendar({
  className,
  classNames,
  showOutsideDays = true,
  captionLayout = "label",
  formatters,
  components,
  ...props
}: React.ComponentProps<typeof DayPicker>) {
  const navButton = cn(
    buttonVariants({ variant: "ghost" }),
    "size-(--cell-size) max-md:min-h-0 p-0 select-none"
  )

  return (
    <DayPicker
      showOutsideDays={showOutsideDays}
      className={cn(
        "p-3 [--cell-size:--spacing(8)] max-md:[--cell-size:--spacing(10)]",
        className
      )}
      captionLayout={captionLayout}
      formatters={{
        formatMonthDropdown: (date) =>
          date.toLocaleString(props.locale?.code, { month: "short" }),
        ...formatters,
      }}
      classNames={{
        root: "w-fit",
        months: "relative flex flex-col gap-4",
        month: "flex w-full flex-col gap-4",
        nav: "absolute inset-x-0 top-0 flex w-full items-center justify-between gap-1",
        button_previous: navButton,
        button_next: navButton,
        month_caption:
          "flex h-(--cell-size) w-full items-center justify-center px-(--cell-size)",
        dropdowns:
          "flex h-(--cell-size) w-full items-center justify-center gap-1.5 text-sm font-medium",
        dropdown_root:
          "relative rounded-md border border-input has-focus-visible:border-ring has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50",
        dropdown: "absolute inset-0 cursor-pointer bg-popover opacity-0",
        caption_label: cn(
          "text-sm font-medium select-none",
          captionLayout !== "label" &&
            "flex h-8 items-center gap-1 rounded-md pr-1 pl-2 [&>svg]:size-3.5 [&>svg]:text-muted-foreground"
        ),
        month_grid: "w-full border-collapse",
        weekdays: "flex",
        weekday:
          "flex-1 rounded-md text-xs font-normal text-muted-foreground select-none",
        week: "mt-2 flex w-full",
        day: "group/day relative aspect-square h-full w-full p-0 text-center select-none",
        today:
          "rounded-md bg-accent text-accent-foreground [&>button]:font-semibold [&>button]:underline [&>button]:underline-offset-4",
        outside: "text-muted-foreground",
        disabled: "text-muted-foreground",
        hidden: "invisible",
        ...classNames,
      }}
      components={{
        Chevron: CalendarChevron,
        DayButton: CalendarDayButton,
        ...components,
      }}
      {...props}
    />
  )
}

function CalendarChevron({ className, orientation }: ChevronProps) {
  const Icon =
    orientation === "left"
      ? ChevronLeftIcon
      : orientation === "right"
        ? ChevronRightIcon
        : ChevronDownIcon

  return <Icon aria-hidden="true" className={cn("size-4", className)} />
}

function CalendarDayButton({
  className,
  day: _day,
  modifiers,
  ...props
}: DayButtonProps) {
  const ref = React.useRef<HTMLButtonElement>(null)
  React.useEffect(() => {
    if (modifiers.focused) {
      ref.current?.focus()
    }
  }, [modifiers.focused])

  return (
    <Button
      ref={ref}
      variant="ghost"
      size="icon"
      data-selected={modifiers.selected || undefined}
      className={cn(
        "size-(--cell-size) max-md:min-h-0 max-md:min-w-0 font-normal data-selected:border data-selected:border-foreground data-selected:bg-primary data-selected:font-semibold data-selected:text-primary-foreground data-selected:hover:bg-primary-hover",
        className
      )}
      {...props}
      // After the props: their "aria-disabled" is undefined for a day that nobody can choose.
      aria-disabled={modifiers.disabled || undefined}
    />
  )
}

export { Calendar }
