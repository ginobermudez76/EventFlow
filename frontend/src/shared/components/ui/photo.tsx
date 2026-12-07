export function EventPhoto({ className = '', alt = 'Público en un encuentro tecnológico' }: { className?: string; alt?: string }) {
  return (
    <div className={`overflow-hidden bg-[#dce8e7] ${className}`}>
      <img
        className="size-full object-cover"
        src="/evento.jpg"
        alt={alt}
        onError={(e) => {
          e.currentTarget.hidden = true
          e.currentTarget.parentElement!.textContent = alt
        }}
      />
    </div>
  )
}
