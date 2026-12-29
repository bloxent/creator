import { Button } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { ADMIN, get, type Kind, type Limits, type Mode } from '../api';
import { Dot, Empty, Pending, Quiet } from '../parts';
import { useWords } from '../words';
import ShareCard from './ShareCard';

export interface ShareRow {
    id: number;
    kind: Kind;
    of: number;
    name: string | null;
    games: number[];
    days: number | null;
    ends_at: number | null;
    /** What it looked like when it was read: whoever saves an older one is told. */
    mark?: string;
    after: 'keep' | 'stop' | 'delete';
    delete_days: number | null;
    amounts: Limits;
    over: boolean;
}
export interface SharesPage {
    staff: boolean;
    roles: { id: number; name: string }[];
    mode: Mode;
    games: { id: number; name: string }[];
    shares: ShareRow[];
}
export const sharesQuery = { queryKey: ['creat-admin', 'shares'], queryFn: () => get<SharesPage>(`${ADMIN}/shares`) };

/** The shares in the order they count: the first that fits a person. */
export default function Shares() {
    const { t, much, day } = useWords();
    const { data, error, refetch } = useQuery(sharesQuery);
    const [card, setCard] = useState<number | 'new' | null>(null);
    if (!data) return <Pending error={error} again={() => void refetch()} />;
    return (
        <>
            <div className='creat-line'>
                <Quiet>{t('shares.about')}</Quiet>
                <Button onClick={() => setCard('new')}>{t('shares.new')}</Button>
            </div>
            {data.shares.length === 0 ? (
                <Empty title={t('shares.none')}>
                    <Quiet>{t('shares.none_text')}</Quiet>
                </Empty>
            ) : (
                <ol className='creat-list'>
                    {data.shares.map((one) => (
                        <li key={one.id}>
                            <button type='button' className='creat-row' onClick={() => setCard(one.id)}>
                                <span>
                                    <span className='creat-state'>
                                        <Dot tone={one.over ? 'bad' : 'good'} />
                                        <span className='creat-strong'>{one.kind === 'person' ? <bdi>{one.name ?? '?'}</bdi> : t(`why.${one.kind}`, { name: one.name ?? '?' })}</span>
                                    </span>
                                    <span className='creat-quiet creat-block'>
                                        {one.kind === 'new' && `${t('shares.days', { count: one.days ?? 0 })} `}
                                        {one.ends_at !== null && t(one.over ? 'shares.ended' : 'shares.ends', { day: day(one.ends_at) })}
                                        {one.kind === 'role' && !data.staff && t('shares.no_staff')}
                                    </span>
                                </span>
                                <span className='creat-has creat-end'>
                                    {(['servers', 'memory', 'cpu', 'disk'] as const).map((what) => (
                                        <span key={what}>{t(`shares.${what}`, { much: one.amounts[what] === null ? t('no_limit') : much(what, one.amounts[what]) })}</span>
                                    ))}
                                </span>
                            </button>
                        </li>
                    ))}
                </ol>
            )}
            {card !== null && <ShareCard id={card === 'new' ? null : card} onClose={() => setCard(null)} />}
        </>
    );
}
