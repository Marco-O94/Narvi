import * as DialogPrimitive from "@radix-ui/react-dialog"
import { XIcon } from "lucide-react"
import * as React from "react"

import { useCloseAll, useOpener } from "@/blocks/actions"
import { InPlace, InPlaceContext } from "@/blocks/in-place"
import { t } from "@/lib/t"
import { DialogThemeContext, useSentPortal } from "@/blocks/sent-portal"
import { cn } from "@/lib/utils"

function Dialog({
  ...props
}: React.ComponentProps<typeof DialogPrimitive.Root>) {
  return <DialogPrimitive.Root data-slot="dialog" {...props} />
}

function DialogTrigger({
  ...props
}: React.ComponentProps<typeof DialogPrimitive.Trigger>) {
  return <DialogPrimitive.Trigger data-slot="dialog-trigger" {...props} />
}

function DialogPortal({
  ...props
}: React.ComponentProps<typeof DialogPrimitive.Portal>) {
  return <DialogPrimitive.Portal data-slot="dialog-portal" container={useSentPortal()} {...props} />
}

function DialogClose({
  ...props
}: React.ComponentProps<typeof DialogPrimitive.Close>) {
  return <DialogPrimitive.Close data-slot="dialog-close" {...props} />
}

function DialogOverlay({
  className,
  ...props
}: React.ComponentProps<typeof DialogPrimitive.Overlay>) {
  return (
    <DialogPrimitive.Overlay
      data-slot="dialog-overlay"
      className={cn(
        "data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 fixed inset-0 z-50 bg-black/60 duration-180",
        className
      )}
      {...props}
    />
  )
}

const look =
  "bg-popover text-popover-foreground data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 data-[state=closed]:zoom-out-95 data-[state=open]:zoom-in-95 fixed top-[50%] left-[50%] z-50 grid max-h-[calc(100svh-2rem)] w-full max-w-[calc(100%-2rem)] overflow-y-auto translate-x-[-50%] translate-y-[-50%] gap-4 rounded-lg border p-6 shadow-raised duration-180 sm:max-w-lg"
const closeLook =
  "text-muted-foreground hover:bg-accent hover:text-foreground focus-visible:ring-ring/50 absolute top-3 right-3 flex size-9 items-center justify-center rounded-md transition-colors outline-none focus-visible:ring-[3px] disabled:pointer-events-none max-md:size-10 [&_svg]:pointer-events-none [&_svg]:shrink-0 [&_svg:not([class*='size-'])]:size-4"

/** The look of the button that closes a window, for a picture of one that is closed. Nobody can press it. */
const DialogCloseMark = ({ className }: { className?: string }) => (
  <span aria-hidden="true" className={cn(closeLook, className)}>
    <XIcon />
  </span>
)

function DialogContent({
  className,
  style,
  children,
  closeLabel = t("Close"),
  closeClassName,
  overlayClassName,
  onLink,
  ...props
}: React.ComponentProps<typeof DialogPrimitive.Content> & {
  /** In the language of the page, for the public site. */
  closeLabel?: string
  /** For the button that closes it. */
  closeClassName?: string
  /** For what covers the page behind it. */
  overlayClassName?: string
  /** After a press on a link that opens in this tab, which can lead to a part of the page under the window. */
  onLink?: () => void
}) {
  const theme = React.useContext(DialogThemeContext)
  const followed = React.useRef(false)
  const takeOpener = useOpener()
  const closeAll = useCloseAll()

  if (React.useContext(InPlaceContext)) {
    return (
      <InPlace className={cn(look, theme && "font-sans", className)} style={style}>
        {children}
        <DialogCloseMark className={closeClassName} />
      </InPlace>
    )
  }

  return (
    <DialogPortal data-slot="dialog-portal">
      <DialogOverlay className={overlayClassName} />
      <DialogPrimitive.Content
        data-slot="dialog-content"
        className={cn(
          look,
          theme && "font-sans",
          className
        )}
        style={{ ...theme, ...style }}
        onClick={({ target }) => {
          if ((target as Element).closest("a:not([target=_blank])")) {
            followed.current = true

            if (onLink) {
              closeAll()
              onLink()
            }
          }
        }}
        onCloseAutoFocus={(event) => {
          const opener = takeOpener()

          // The focus on the button that opened the window would scroll the page back to it.
          if ((followed.current && onLink) || opener === null) {
            event.preventDefault()
          } else if (opener) {
            event.preventDefault()
            opener.focus()
          }

          followed.current = false
        }}
        {...props}
      >
        {children}
        <DialogPrimitive.Close className={cn(closeLook, closeClassName)}>
          <XIcon />
          <span className="sr-only">{closeLabel}</span>
        </DialogPrimitive.Close>
      </DialogPrimitive.Content>
    </DialogPortal>
  )
}

function DialogHeader({ className, ...props }: React.ComponentProps<"div">) {
  return (
    <div
      data-slot="dialog-header"
      className={cn("flex flex-col gap-2 text-center sm:text-left", className)}
      {...props}
    />
  )
}

function DialogFooter({ className, ...props }: React.ComponentProps<"div">) {
  return (
    <div
      data-slot="dialog-footer"
      className={cn(
        "flex flex-col-reverse gap-2 sm:flex-row sm:justify-end",
        className
      )}
      {...props}
    />
  )
}

function DialogTitle({
  className,
  ...props
}: React.ComponentProps<typeof DialogPrimitive.Title>) {
  return (
    <DialogPrimitive.Title
      data-slot="dialog-title"
      className={cn("pr-8 text-base/6 font-semibold", className)}
      {...props}
    />
  )
}

function DialogDescription({
  className,
  ...props
}: React.ComponentProps<typeof DialogPrimitive.Description>) {
  return (
    <DialogPrimitive.Description
      data-slot="dialog-description"
      className={cn("text-muted-foreground text-sm/6", className)}
      {...props}
    />
  )
}

export {
  Dialog,
  DialogClose,
  DialogCloseMark,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogOverlay,
  DialogPortal,
  DialogThemeContext,
  DialogTitle,
  DialogTrigger,
}
