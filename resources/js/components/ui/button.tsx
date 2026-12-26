import { Slot, Slottable } from "@radix-ui/react-slot"
import { cva, type VariantProps } from "class-variance-authority"
import * as React from "react"

import { cn } from "@/lib/utils"

const buttonVariants = cva(
  "inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-md text-sm font-medium transition-[color,background-color,border-color,box-shadow] aria-disabled:pointer-events-none aria-disabled:opacity-50 [&_svg]:pointer-events-none [&_svg:not([class*='size-'])]:size-4 [&_svg]:shrink-0 outline-none focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px] aria-invalid:border-danger aria-invalid:ring-danger/30",
  {
    variants: {
      variant: {
        default:
          "bg-primary text-primary-foreground hover:bg-primary-hover",
        destructive:
          "bg-destructive text-white hover:bg-destructive/90",
        outline:
          "border bg-card text-card-foreground hover:bg-accent hover:text-accent-foreground",
        secondary:
          "bg-secondary text-secondary-foreground hover:bg-secondary/80",
        ghost: "hover:bg-accent hover:text-accent-foreground",
        link: "text-foreground underline decoration-muted-foreground underline-offset-4 hover:decoration-current",
      },
      size: {
        default: "h-9 px-4 py-2 has-[>svg]:px-3 max-md:min-h-10",
        sm: "h-8 px-3 has-[>svg]:px-2.5 max-md:min-h-10",
        lg: "h-10 px-6 has-[>svg]:px-4",
        icon: "size-9 max-md:min-h-10 max-md:min-w-10",
      },
    },
    defaultVariants: {
      variant: "default",
      size: "default",
    },
  }
)

/**
 * What picks the icon of a button by its words, or null for no icon. The panel gives one. The blocks and the pages of the
 * public site have none, also in the previews of the panel: the site writes its own words.
 */
const ButtonIconContext = React.createContext<
  | ((
      content: React.ReactNode,
      variant: VariantProps<typeof buttonVariants>["variant"]
    ) => React.ComponentType<React.SVGProps<SVGSVGElement>> | undefined)
  | null
>(null)

function Button({
  className,
  variant = "default",
  size,
  asChild = false,
  disabled = false,
  onClick,
  children,
  ...props
}: React.ComponentProps<"button"> &
  VariantProps<typeof buttonVariants> & {
    asChild?: boolean
  }) {
  const Comp = asChild ? Slot : "button"
  const pickIcon = React.useContext(ButtonIconContext)
  const Icon = size === "icon" ? undefined : pickIcon?.(children, variant)

  return (
    <Comp
      data-slot="button"
      className={cn(buttonVariants({ variant, size, className }))}
      // Not "disabled": a button that turns itself off while it sends would lose the keyboard focus.
      aria-disabled={disabled || undefined}
      onClick={disabled ? (event) => event.preventDefault() : onClick}
      {...props}
    >
      {Icon && <Icon aria-hidden="true" />}
      {asChild ? <Slottable>{children}</Slottable> : children}
    </Comp>
  )
}

export { Button, ButtonIconContext, buttonVariants }
