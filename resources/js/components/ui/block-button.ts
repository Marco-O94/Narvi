import { cva } from "class-variance-authority"

/** The look of what a visitor presses in a page: core/button, which is a link, and the button of core/dialog. */
const blockButtonVariants = cva(
  // The focus outline is inside the button, where its text colour always contrasts.
  "inline-flex w-fit max-w-full items-center justify-center rounded-md text-center font-semibold transition-colors not-first:mt-2 focus-visible:outline-2 focus-visible:-outline-offset-4 focus-visible:outline-current",
  {
    variants: {
      variant: {
        primary:
          "bg-primary text-primary-foreground hover:bg-primary-hover active:translate-y-px",
        secondary:
          "bg-secondary text-secondary-foreground hover:bg-secondary/80 active:translate-y-px",
        outline: "inset-ring inset-ring-current/40 hover:bg-current/10",
        link: "px-0! underline decoration-1 underline-offset-4 hover:decoration-2",
      },
      size: {
        sm: "min-h-9 px-4 py-1.5 text-sm",
        md: "min-h-11 px-5 py-2 text-base",
        lg: "min-h-13 px-7 py-3 text-lg",
      },
    },
  }
)

export { blockButtonVariants }
