import { BlockImage } from "@/lib/block-image"
import { cn } from "@/lib/utils"

/** How much of the photo the veil lets through. The colours are those of the "veil-" classes in resources/css/app.css. */
const veils = {
  none: "hidden",
  light: "bg-background/70",
  dark: "bg-background/70",
  primary: "bg-background/90",
}

/**
 * A photo behind the content of a block, which has the classes "relative isolate" and that of the veil. A decoration, and nothing for
 * the pointer: a press on it is one on the block.
 */
function Backdrop({ image, overlay }: { image: string; overlay: keyof typeof veils }) {
  return (
    <div aria-hidden="true" className="pointer-events-none absolute inset-0 -z-10 overflow-hidden rounded-[inherit]">
      <BlockImage src={image} alt="" className="size-full object-cover" />
      <div className={cn("absolute inset-0", veils[overlay])} />
    </div>
  )
}

export { Backdrop }
