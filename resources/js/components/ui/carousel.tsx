import { ChevronLeft, ChevronRight } from "lucide-react"
import * as React from "react"

import { useTarget } from "@/blocks/actions"
import { Button } from "@/components/ui/button"
import { cn } from "@/lib/utils"

/** A row that the browser scrolls and stops at each slide. The slides are all in the page, and nothing moves by itself. */
function Carousel({
  label,
  previousLabel,
  nextLabel,
  className,
  slideClassName,
  children,
}: {
  label: string
  previousLabel: string
  nextLabel: string
  className?: string
  slideClassName?: string
  children?: React.ReactNode
}) {
  const id = React.useId()
  const track = React.useRef<HTMLDivElement>(null)
  const [atStart, setAtStart] = React.useState(true)
  const [atEnd, setAtEnd] = React.useState(false)
  const slides = React.Children.toArray(children)

  React.useEffect(() => {
    const element = track.current!
    const measure = () => {
      setAtStart(element.scrollLeft <= 1)
      // Widths have fractions, and scrollWidth does not.
      setAtEnd(element.scrollLeft + element.clientWidth >= element.scrollWidth - 1)
    }
    const observer = new ResizeObserver(measure)
    observer.observe(element)
    element.addEventListener("scroll", measure, { passive: true })

    return () => {
      observer.disconnect()
      element.removeEventListener("scroll", measure)
    }
  }, [slides.length])

  const move = (direction: 1 | -1) =>
    track.current!.scrollBy({ left: direction * track.current!.clientWidth })

  useTarget(
    (what, index) => {
      const shown = track.current!.children as HTMLCollectionOf<HTMLElement>

      if (what !== "show") {
        move(what === "next" ? 1 : -1)
      } else if (shown[index - 1]) {
        track.current!.scrollTo({ left: shown[index - 1].offsetLeft - shown[0].offsetLeft })
      }
    },
    { controls: id }
  )

  return (
    <section id={id} data-slot="carousel" aria-roledescription="carousel" aria-label={label}>
      <div
        ref={track}
        role="group"
        aria-label={label}
        tabIndex={0}
        onKeyDown={(event) => {
          const direction = ({ ArrowRight: 1, ArrowLeft: -1 } as const)[event.key]

          // An arrow pressed in a field of a slide is for the field.
          if (direction && event.target === event.currentTarget) {
            event.preventDefault()
            move(direction)
          }
        }}
        className={cn(
          // The padding keeps the focus outlines of the slides from being cut.
          "-m-1 flex snap-x snap-mandatory scroll-px-1 overflow-x-auto overflow-y-hidden scroll-smooth rounded-sm p-1 focus-visible:outline-2 focus-visible:outline-current",
          className
        )}
      >
        {slides.map((slide, index) => (
          <div
            key={index}
            role="group"
            aria-roledescription="slide"
            aria-label={`${index + 1} / ${slides.length}`}
            className={cn("grid min-w-0 shrink-0 snap-start *:my-0! *:min-w-0", slideClassName)}
          >
            {slide}
          </div>
        ))}
      </div>
      <div className={cn("mt-4 flex gap-2", atStart && atEnd && "hidden")}>
        <Button type="button" variant="outline" size="icon" className="size-11" aria-label={previousLabel} disabled={atStart} onClick={() => move(-1)}>
          <ChevronLeft aria-hidden="true" />
        </Button>
        <Button type="button" variant="outline" size="icon" className="size-11" aria-label={nextLabel} disabled={atEnd} onClick={() => move(1)}>
          <ChevronRight aria-hidden="true" />
        </Button>
      </div>
    </section>
  )
}

export { Carousel }
