import { ChevronLeft, ChevronRight } from "lucide-react"
import * as React from "react"

import { useTarget } from "@/blocks/actions"
import { useMovement } from "@/blocks/movement"
import { Button } from "@/components/ui/button"
import { cn } from "@/lib/utils"

/** Where each slide starts, and the one that the row shows first now. */
function placesIn(track: HTMLElement) {
  const slides = [...track.children] as HTMLElement[]
  const starts = slides.map((slide) => slide.offsetLeft - slides[0].offsetLeft)
  const nearest = (left: number) => {
    const distances = starts.map((start) => Math.abs(start - left))

    return distances.indexOf(Math.min(...distances))
  }

  return { starts, nearest, first: nearest(track.scrollLeft) }
}

/**
 * A row that the browser scrolls and stops at each slide. The slides are all in the page, and nothing moves by itself. With "loop" the
 * order of the slides turns, so that something comes after the last one, also where all of them fit and nothing can scroll.
 */
function Carousel({
  label,
  previousLabel,
  nextLabel,
  arrows = true,
  loop: isLoop = false,
  className,
  slideClassName,
  children,
}: {
  label: string
  previousLabel: string
  nextLabel: string
  /** False where the page has buttons of its own. */
  arrows?: boolean
  loop?: boolean
  className?: string
  slideClassName?: string
  children?: React.ReactNode
}) {
  const id = React.useId()
  const track = React.useRef<HTMLDivElement>(null)
  const [atStart, setAtStart] = React.useState(true)
  const [atEnd, setAtEnd] = React.useState(false)
  const [said, setSaid] = React.useState("")
  const slides = React.Children.toArray(children)
  const count = slides.length
  const loop = isLoop && count > 1
  const { isPaused } = useMovement()
  // The slide at the start of the row, and where the row stands once it is there: at that slide, or at the one after it.
  const [turn, setTurn] = React.useState({ from: 0, at: 0, fades: false })
  const order = slides.map((_, index) => (turn.from + index) % count)

  React.useLayoutEffect(() => {
    if (loop) {
      const element = track.current!
      element.scrollTo({ left: placesIn(element).starts[turn.at] ?? 0, behavior: "instant" })

      if (turn.fades) {
        element.animate?.([{ opacity: 0.55 }, { opacity: 1 }], { duration: 380 })
      }
    }
  }, [loop, turn])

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
  }, [count])

  // After a swipe there is a slide on both sides again. Not in a browser that does not say when it ends: there it stops at the last one.
  React.useEffect(() => {
    const element = track.current!
    const onEnd = () => {
      const { first, starts } = placesIn(element)

      if (first !== 1 && element.scrollLeft > 1 && starts[1] <= element.scrollWidth - element.clientWidth) {
        setTurn({ from: (turn.from + first - 1) % count, at: 1, fades: false })
      }
    }

    if (loop) {
      element.addEventListener("scrollend", onEnd)

      return () => element.removeEventListener("scrollend", onEnd)
    }
  }, [loop, count, turn])

  const turnTo = (index: number) => setTurn({ from: (index + count) % count, at: 0, fades: !isPaused })

  const move = (direction: 1 | -1) => {
    if (loop) {
      turnTo(turn.from + placesIn(track.current!).first + direction)
    } else {
      track.current!.scrollBy({ left: direction * track.current!.clientWidth })
    }
  }

  useTarget(
    (what, index) => {
      const { scrollLeft, clientWidth, scrollWidth } = track.current!
      const { starts, nearest, first } = placesIn(track.current!)
      let at = index - 1

      if (what !== "show") {
        const direction = what === "next" ? 1 : -1
        at = loop
          ? (turn.from + first + direction + count) % count
          : // The slide where the browser will stop.
            nearest(Math.max(0, Math.min(scrollLeft + direction * clientWidth, scrollWidth - clientWidth)))
        move(direction)
      } else if (loop && slides[at]) {
        turnTo(at)
      } else if (slides[at]) {
        track.current!.scrollTo({ left: starts[at] })
      }

      if (slides[at]) {
        setSaid(`${at + 1} / ${count}`)
      }
    },
    { controls: id }
  )

  return (
    <section id={id} data-slot="carousel" aria-roledescription="carousel" aria-label={label}>
      {/* What the press on another block did, for who does not see it. */}
      <span role="status" className="sr-only">
        {said}
      </span>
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
        {order.map((index) => (
          <div
            key={index}
            role="group"
            aria-roledescription="slide"
            aria-label={`${index + 1} / ${count}`}
            className={cn("grid min-w-0 shrink-0 snap-start *:my-0! *:min-w-0", slideClassName)}
          >
            {slides[index]}
          </div>
        ))}
      </div>
      <div className={cn("mt-4 flex gap-2", (!arrows || (!loop && atStart && atEnd)) && "hidden")}>
        <Button type="button" variant="outline" size="icon" className="size-11" aria-label={previousLabel} disabled={!loop && atStart} onClick={() => move(-1)}>
          <ChevronLeft aria-hidden="true" />
        </Button>
        <Button type="button" variant="outline" size="icon" className="size-11" aria-label={nextLabel} disabled={!loop && atEnd} onClick={() => move(1)}>
          <ChevronRight aria-hidden="true" />
        </Button>
      </div>
    </section>
  )
}

export { Carousel }
