import type { ReactNode } from 'react';
import { AMOUNTS, type Limits, type Mode, type Share, type Size, type What } from './api';
import { Quiet } from './parts';
import { useWords } from './words';

/** What is taken, and what a wish would take, of one amount. */
export function Bar({ name, taken, wish = 0, limit, children }: { name: string; taken: number; wish?: number; limit: number | null; children: ReactNode }) {
    const whole = limit === null ? 0 : Math.max(limit, taken + wish, 1);
    const over = limit !== null && taken + wish > limit;
    return (
        <div className='creat-bar' data-over={over || undefined}>
            <div className='creat-bar-text'>
                <span>{name}</span>
                <span className='creat-bar-much'>{children}</span>
            </div>
            {limit !== null && (
                <div className='creat-bar-line' role='meter' aria-label={name} aria-valuemin={0} aria-valuemax={limit} aria-valuenow={Math.min(limit, taken + wish)}>
                    <span style={{ width: `${(taken / whole) * 100}%` }} />
                    {wish > 0 && <span data-wish style={{ width: `${(wish / whole) * 100}%` }} />}
                </div>
            )}
        </div>
    );
}

/** What of an amount is taken for good: with "only what runs counts" memory and processor are only taken by what runs. */
export const breathes = (mode: Mode, what: What) => mode === 'running' && (what === 'memory' || what === 'cpu');
/** The most a new server can have of it. null: no limit. */
export const leftOf = (share: Share, mode: Mode, what: What, limits: Limits = share.limits) => (limits[what] === null ? null : Math.max(0, limits[what] - (breathes(mode, what) ? 0 : share.all[what])));

/** The whole share, with what a wish would take from it. */
export default function ShareBars({ share, mode, wish, only }: { share: Share; mode: Mode; wish?: Size; only?: readonly What[] }) {
    const { t, much } = useWords();
    return (
        <div className='creat-bars'>
            {(only ?? AMOUNTS).map((what) => {
                const runs = breathes(mode, what);
                const taken = runs ? share.on[what as 'memory' | 'cpu'] : share.all[what];
                const limit = runs ? share.runs[what as 'memory' | 'cpu'] : share.limits[what];
                const more = wish ? (what === 'servers' ? 1 : wish[what]) : 0;
                if (limit === 0 && taken === 0 && more === 0) return null;
                const over = limit !== null && taken + more > limit;
                return (
                    <Bar key={what} name={t(`what.${what}`)} taken={taken} wish={more} limit={limit}>
                        {limit === null
                            ? t('bar.endless', { much: much(what, taken + more) })
                            : runs && wish
                              ? over
                                  ? t('bar.later', { much: much(what, limit) })
                                  : t('bar.runs_left', { much: much(what, limit - taken - more) })
                              : runs
                                ? t('bar.runs', { much: much(what, taken), limit: much(what, limit) })
                                : over
                                  ? t('bar.over', { much: much(what, taken + more - limit) })
                                  : wish
                                    ? t('bar.left', { much: much(what, limit - taken - more) })
                                    : t('bar.taken', { much: much(what, taken), limit: much(what, limit) })}
                    </Bar>
                );
            })}
        </div>
    );
}

/** Which share counts, and why this one. */
export function Why({ share }: { share: Share }) {
    const { t, day } = useWords();
    const counts = share.why.find((one) => one.state === 'counts');
    const behind = share.why.filter((one) => one.state === 'behind');
    const name = (one: Share['why'][number]) => t(`why.${one.kind}`, { name: one.name ?? '' });
    return (
        <>
            {counts && (
                <Quiet>
                    {t('why.counts', { name: name(counts) })}
                    {behind.length > 0 && ` ${t('why.before', { name: name(behind[0]!) })}`}
                    {share.until !== null && ` ${t('why.until', { day: day(share.until) })}`}
                </Quiet>
            )}
            {share.ended && <p className='creat-wrong'>{t(`ended.${share.ended.after}`, { day: day(share.ended.at ?? 0), later: day(share.ended.deletes ?? 0) })}</p>}
        </>
    );
}
