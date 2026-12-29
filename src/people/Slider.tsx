import { useId } from 'react';
import type { Three } from '../api';
import { useWords } from '../words';

/** Steps people think in: half gigabytes for small servers, whole ones for large ones. */
export const stepOf = (what: keyof Three, most: number) => (what === 'cpu' ? (most > 1000 ? 50 : 10) : most <= 1024 ? 64 : most <= 4096 ? 256 : most <= 32_768 ? 512 : 1024);

export default function Slider({ what, value, least, most, onChange, help }: { what: keyof Three; value: number; least: number; most: number; onChange: (value: number) => void; help?: string }) {
    const { t, much } = useWords();
    const id = useId();
    const step = stepOf(what, most);
    // The ends are the owner's, whatever the step is: 700 MB stays 700 MB.
    const first = Math.ceil((least + 1) / step) * step;
    const stops = most <= least ? 0 : Math.max(1, Math.ceil((most - first) / step) + 1);
    const at = value <= least ? 0 : value >= most ? stops : Math.round((value - first) / step) + 1;
    const of = (place: number) => (place <= 0 ? least : place >= stops ? most : Math.min(most, first + (place - 1) * step));
    return (
        <div className='creat-slider'>
            <div className='creat-bar-text'>
                <label htmlFor={id}>{t(`what.${what}`)}</label>
                <output htmlFor={id} className='creat-strong'>
                    {much(what, value)}
                </output>
            </div>
            <input id={id} type='range' min={0} max={stops} step={1} value={at} disabled={stops === 0} aria-valuetext={much(what, value)} style={{ '--at': stops ? at / stops : 1 } as React.CSSProperties} onChange={(event) => onChange(of(Number(event.target.value)))} />
            <div className='creat-bar-text creat-quiet'>
                <span>{much(what, least)}</span>
                <span>{help ?? much(what, most)}</span>
            </div>
        </div>
    );
}
