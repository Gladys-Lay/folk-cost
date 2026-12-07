import { bs } from "../../lib/formato"

export interface QrPago { imagen: string; banco: string; cuenta: string; beneficiario: string; monto: number; motivo: string; vigencia: string; enlace?: string }

/*
  QR de pago generado por el sistema (como el de la app del banco): banco, código QR,
  cuenta, beneficiario, motivo, monto exacto y vigencia. Los datos de la cuenta son de demostración.
*/
export default function TarjetaQr({ qr, compacta = false }: { qr: QrPago; compacta?: boolean }) {
  return (
    <figure className="sobre-foto mx-auto w-full max-w-[18rem] rounded-2xl border border-gray-200 bg-[#ffffff] p-4 text-[#1c130d] shadow-sm">
      <div className="flex items-center justify-center gap-2">
        <span className="flex h-7 w-7 items-center justify-center rounded-full bg-[#1c130d] text-xs font-bold text-[#e7b53c]">$</span>
        <span className="text-sm font-bold tracking-tight">{qr.banco}</span>
      </div>
      <img src={qr.imagen} alt={`Código QR para pagar ${bs(qr.monto)} a ${qr.beneficiario}`} className={`mx-auto mt-3 ${compacta ? "w-52" : "w-60"}`} />
      <dl className="mt-3 space-y-0.5 text-[11px] leading-snug">
        <div className="text-center"><dt className="inline font-semibold">Cuenta: </dt><dd className="inline font-mono">{qr.cuenta}</dd></div>
        <div><dt className="inline font-semibold">Beneficiario: </dt><dd className="inline uppercase">{qr.beneficiario}</dd></div>
        <div><dt className="inline font-semibold">Motivo: </dt><dd className="inline">{qr.motivo}</dd></div>
        <div className="flex justify-between gap-2">
          <span><dt className="inline font-semibold">Monto: </dt><dd className="inline">BOB {qr.monto.toFixed(2)}</dd></span>
          <span><dt className="inline font-semibold">Vigencia: </dt><dd className="inline">{qr.vigencia}</dd></span>
        </div>
      </dl>
      <figcaption className="mt-2 border-t border-gray-100 pt-2 text-center text-[10px] text-gray-500">
        QR generado por el sistema · cuenta de demostración
        {qr.enlace && (
          <a href={qr.enlace} target="_blank" rel="noreferrer" className="mt-1 block font-medium text-[#1c130d] underline underline-offset-2">
            {qr.enlace.startsWith("https://") ? "Abrir la vista en línea" : "Abrir la vista (solo en esta PC: inicia tunel-qr.ps1)"}
          </a>
        )}
      </figcaption>
    </figure>
  )
}
