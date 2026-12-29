import { Button, Input, PanelLink, Switch, useDebouncedCallback } from '@pterodactyl/sdk';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { ADMIN, get, type Mode, type Share } from '../api';
import { Ask, Dot, Empty, Pending, Quiet } from '../parts';
import ShareBars, { breathes } from '../ShareBars';
import { useWords } from '../words';
import ShareCard from './ShareCard';

interface Row {
    id: number;
    name: string;
    admin: boolean;
    share: Share;
}
interface Person {
    id: number;
    name: string;
    share: Share;
    servers: { id: number; short: string; name: string; node: string; memory: number; cpu: number; disk: number; runs: boolean }[];
}

/** Who has what, and which share says so. */
export default function People() {
    const { t, much, number } = useWords();
    const [what, setWhat] = useState('');
    const [typed, setTyped] = useState('');
    const [some, setSome] = useState(false);
    const [page, setPage] = useState(1);
    const [card, setCard] = useState<Row | null>(null);
    const later = useDebouncedCallback((text: string) => {
        setWhat(text);
        setPage(1);
    }, 250);
    const { data, error, refetch } = useQuery({ queryKey: ['creat-admin', 'people', what, some, page], queryFn: () => get<{ page: number; pages: number; total: number; mode: Mode; people: Row[] }>(`${ADMIN}/people`, { what, page, with: some ? 1 : 0 }), placeholderData: keepPreviousData });
    if (!data) return <Pending error={error} again={() => void refetch()} />;
    const amount = (one: Row, key: 'memory' | 'disk' | 'servers') => {
        // Beside a running share stands what runs, not everything there is.
        const runs = key === 'memory' && breathes(data.mode, key);
        const taken = runs ? one.share.on.memory : one.share.all[key];
        const limit = runs ? one.share.runs.memory : one.share.limits[key];
        return limit === null ? much(key, taken) : t(runs ? 'bar.runs' : 'people_admin.of', { much: much(key, taken), limit: much(key, limit) });
    };
    return (
        <>
            <div className='creat-line'>
                <div className='creat-search'>
                    <Input
                        type='search'
                        aria-label={t('people_admin.search')}
                        placeholder={t('people_admin.search')}
                        value={typed}
                        onChange={(event) => {
                            setTyped(event.target.value);
                            later(event.target.value);
                        }}
                    />
                </div>
                <Switch
                    checked={some}
                    onChange={(yes) => {
                        setSome(yes);
                        setPage(1);
                    }}
                    label={t('people_admin.with')}
                />
            </div>
            {data.people.length === 0 ? (
                <Empty title={t('people_admin.none')} />
            ) : (
                <ul className='creat-list'>
                    {data.people.map((one) => (
                        <li key={one.id}>
                            <button type='button' className='creat-row' onClick={() => setCard(one)}>
                                <span>
                                    <bdi className='creat-strong'>{one.name}</bdi>
                                    <span className='creat-quiet creat-block'>
                                        {one.share.has ? t(`why.${one.share.why.find((two) => two.state === 'counts')!.kind}`, { name: one.share.why.find((two) => two.state === 'counts')!.name ?? '' }) : t('why.none')}
                                    </span>
                                </span>
                                <span className='creat-has creat-end'>
                                    <span>{t('people_admin.servers', { much: amount(one, 'servers') })}</span>
                                    <span>{t('people_admin.memory', { much: amount(one, 'memory') })}</span>
                                    <span>{t('people_admin.disk', { much: amount(one, 'disk') })}</span>
                                </span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            {data.pages > 1 && (
                <div className='creat-line'>
                    <Button isSecondary disabled={page <= 1} onClick={() => setPage(page - 1)}>
                        {t('earlier')}
                    </Button>
                    <Quiet>{t('page', { page: number(data.page), pages: number(data.pages) })}</Quiet>
                    <Button isSecondary disabled={page >= data.pages} onClick={() => setPage(page + 1)}>
                        {t('further')}
                    </Button>
                </div>
            )}
            {card && <PersonCard id={card.id} name={card.name} mode={data.mode} onClose={() => setCard(null)} />}
        </>
    );
}

function PersonCard({ id, name, mode, onClose }: { id: number; name: string; mode: Mode; onClose: () => void }) {
    const { t, much, day } = useWords();
    const [own, setOwn] = useState(false);
    const { data, error, refetch } = useQuery({ queryKey: ['creat-admin', 'person', id], queryFn: () => get<Person>(`${ADMIN}/people/${id}`) });
    if (own && data) {
        const has = data.share.why.find((one) => one.kind === 'person');
        return <ShareCard id={has?.id ?? null} start={has ? undefined : { kind: 'person', of: id, name, amounts: data.share.limits }} onClose={onClose} />;
    }
    return (
        <Ask
            wide
            title={name}
            onClose={onClose}
            footer={
                <>
                    <Button.Text onClick={onClose}>{t('close')}</Button.Text>
                    <Button disabled={!data} onClick={() => setOwn(true)}>
                        {t('people_admin.own')}
                    </Button>
                </>
            }
        >
            {!data ? (
                <Pending error={error} again={() => void refetch()} />
            ) : (
                <>
                    <ShareBars share={data.share} mode={mode} />
                    <div>
                        <h3 className='creat-label creat-strong'>{t('people_admin.fits')}</h3>
                        {data.share.why.length === 0 && <Quiet>{t('why.none')}</Quiet>}
                        <ol className='creat-stack creat-tight'>
                            {data.share.why.map((one) => (
                                <li key={one.id} className='creat-state'>
                                    <Dot tone={one.state === 'counts' ? 'good' : one.state === 'over' ? 'bad' : 'quiet'} />
                                    <span>
                                        {t(`why.${one.kind}`, { name: one.name ?? '' })}: {t(`why.is_${one.state}`, { day: day(one.ends_at ?? 0) })}
                                    </span>
                                </li>
                            ))}
                        </ol>
                    </div>
                    {data.servers.length > 0 && (
                        <ul className='creat-list'>
                            {data.servers.map((one) => (
                                <li key={one.id} className='creat-row'>
                                    <div>
                                        <p className='creat-state'>
                                            {mode === 'running' && <Dot tone={one.runs ? 'good' : 'quiet'} />}
                                            <PanelLink className='creat-link creat-strong' destination={{ to: '/server/$id', params: { id: one.short } }}>
                                                <bdi>{one.name}</bdi>
                                            </PanelLink>
                                        </p>
                                        <Quiet>
                                            <bdi>{one.node}</bdi>
                                        </Quiet>
                                    </div>
                                    <span className='creat-has creat-end'>
                                        <span>{much('memory', one.memory)}</span>
                                        <span>{much('cpu', one.cpu)}</span>
                                        <span>{t('has.disk', { size: much('disk', one.disk) })}</span>
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </>
            )}
        </Ask>
    );
}
