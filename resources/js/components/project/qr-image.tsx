type Props = {
  svg: string;
  label: string;
  className?: string;
};

/** The server-drawn QR, shown as an image so the markup is never injected. */
export function QrImage({ svg, label, className }: Props) {
  return (
    <img
      alt={label}
      className={className}
      height={220}
      src={`data:image/svg+xml;utf8,${encodeURIComponent(svg)}`}
      width={220}
    />
  );
}
