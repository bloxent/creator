import { Button, http, PageContentBlock, PageHeading, PanelLink, Spinner, toast, usePanelLocation, usePanelNavigate } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { frontQuery, goesOn, PEOPLE, SERVER, statesQuery, why, wordOf, type Front, type Mine, type Three, type Wish } from './api';
import { Ask, Dot, Empty, Has, Pending, Quiet } from './parts';
import Make from './people/Make';
import SizeCard from './people/SizeCard';
import Swap from './people/Swap';
import ShareBars, { Why } from './ShareBars';
import { useWords } from './words';
import { moodOf, sceneOf, World } from './World';

/** The largest server on the page gives the scale, so that two next to each other can be compared. */
const scale = (front: Front): Three => {
    const all = [...front.servers, ...front.wishes].map((one) => one.size);
    const most = (what: keyof Three) => Math.max(1, ...all.map((one) => one[what]));
    return { memory: most('memory'), cpu: most('cpu'), disk: most('disk') };
};

export default function People() {
    const { t, dir, silent } = useWords();
    const client = useQueryClient();
    const search = usePanelLocation().search as Record<string, unknown> | undefined;
    const go = usePanelNavigate();
    const { data, error, refetch } = useQuery({ ...frontQuery, refetchInterval: ({ state }) => (goesOn(state.data) ? 3000 : 30_000) });
    const states = useQuery({ ...statesQuery, enabled: !!data?.servers.length, refetchInterval: goesOn(data) ? 4000 : 10_000 });
    const [swap, setSwap] = useState<Mine | null>(null);
    const [size, setSize] = useState<Mine | null>(null);
    const making = search?.new !== undefined;
    const open = (yes: boolean) => void go({ extension: 'creator', screen: 'people', ...(yes ? { search: { new: 1 } } : {}), replace: !yes });
    const again = () => void client.invalidateQueries({ queryKey: ['creat'] });

    if (silent || !data) {
        return (
            <PageContentBlock title={t('people.title') || 'Creator'}>
                {silent ? <Spinner size='large' centered /> : <Pending error={error} again={() => void refetch()} />}
            </PageContentBlock>
        );
    }
    const may = data.open && data.share.has && data.games.length > 0;
    const most = scale(data);
    return (
        <PageContentBlock title={t('people.title')}>
            <div dir={dir} className='creat-page'>
                <div className='creat-line'>
                    <PageHeading title={t('people.title')} description={data.text || t(data.mode === 'running' ? 'people.about_running' : 'people.about')} />
                    {may && <Button onClick={() => open(true)}>{t('people.new')}</Button>}
                </div>
                {data.share.has || data.servers.length > 0 ? (
                    <section className='creat-box' aria-label={t('people.share')}>
                        <h2>{t('people.share')}</h2>
                        <ShareBars share={data.share} mode={data.mode} />
                        <Why share={data.share} />
                    </section>
                ) : null}
                {data.wishes.length > 0 && (
                    <div className='creat-grid'>
                        {data.wishes.map((one) => (
                            <WishCard key={one.id} one={one} most={most} again={again} />
                        ))}
                    </div>
                )}
                {data.servers.length > 0 ? (
                    <div className='creat-grid'>
                        {data.servers.map((one) => (
                            <ServerCard key={one.id} one={one} front={data} most={most} state={states.data?.[one.id]} again={again} onSwap={() => setSwap(one)} onSize={() => setSize(one)} />
                        ))}
                    </div>
                ) : (
                    data.wishes.length === 0 && (
                        <Empty title={t(may ? 'people.none' : !data.open ? 'people.closed' : data.share.has ? 'people.no_games' : 'people.no_share')}>
                            <Quiet>{t(may ? 'people.none_text' : 'people.ask_owner')}</Quiet>
                            {may && <Button onClick={() => open(true)}>{t('people.new')}</Button>}
                        </Empty>
                    )
                )}
                {making && may && <Make front={data} onClose={() => open(false)} />}
                {swap && <Swap id={swap.id} name={swap.name} onClose={() => setSwap(null)} onDone={again} />}
                {size && <SizeCard id={size.id} name={size.name} look={{ scene: sceneOf(size, size.id), seed: size.id }} mode={data.mode} mayDelete={data.delete && size.own} mayResize={data.resize && size.own} maySwitch={size.switch} onClose={() => setSize(null)} onDone={again} />}
            </div>
        </PageContentBlock>
    );
}

function ServerCard({ one, front, most, state, again, onSwap, onSize }: { one: Mine; front: Front; most: Three; state: string | null | undefined; again: () => void; onSwap: () => void; onSize: () => void }) {
    const { t } = useWords();
    const [busy, setBusy] = useState(false);
    const on = state === 'running' || state === 'starting';
    const word = one.step ? `step.${one.step}` : one.status !== null ? 'state.closed' : one.moving ? 'state.moving' : state ? `state.${state}` : 'state.unknown';
    const start = async () => {
        setBusy(true);
        try {
            await http.post(`${SERVER(one.id)}/start`, { stop: [] });
            toast.success(t('started', { name: one.name }));
        } catch (error) {
            // It does not fit: which one may go off for it?
            if (['full_memory', 'full_cpu'].includes(wordOf(error) ?? '')) onSwap();
            else toast.error(why(error));
        }
        setBusy(false);
        again();
    };
    const stop = async () => {
        setBusy(true);
        try {
            await http.post(`/api/client/servers/${one.id}/power`, { signal: 'stop' });
        } catch (error) {
            toast.error(why(error));
        }
        setBusy(false);
        again();
    };
    return (
        <article className='creat-card'>
            <World small scene={sceneOf(one, one.id)} seed={one.id} mood={one.step ? 'dawn' : moodOf(one.status !== null ? 'offline' : state)} size={one.size} most={most} />
            <div className='creat-card-body'>
                <div>
                    <h2>
                        <PanelLink destination={{ to: '/server/$id', params: { id: one.id } }} className='creat-link'>
                            <bdi>{one.name}</bdi>
                        </PanelLink>
                    </h2>
                    {one.game && one.game !== one.name && (
                        <Quiet>
                            <bdi>{one.game}</bdi>
                        </Quiet>
                    )}
                </div>
                <p className='creat-state'>
                    <Dot tone={one.step || one.moving || state === 'starting' || state === 'stopping' ? 'wait' : state === 'running' ? 'good' : 'quiet'} />
                    <span>{t(word)}</span>
                </p>
                <Has size={one.size} />
                {one.problem && <Quiet>{one.problem}</Quiet>}
                {one.held && !on && !one.moving && (
                    <p className='creat-quiet'>
                        {t('held')} {one.held.message}
                    </p>
                )}
                <div className='creat-card-end'>
                    {!one.step && one.status === null && one.start && (
                        <div className='creat-buttons'>
                            {on ? (
                                <Button isSecondary isLoading={busy} onClick={() => void stop()}>
                                    {t('stop')}
                                </Button>
                            ) : (
                                <Button isLoading={busy} disabled={one.moving || state === 'stopping'} onClick={() => void start()}>
                                    {t('start')}
                                </Button>
                            )}
                            {one.own && (front.resize || front.delete) && (
                                <Button isSecondary onClick={onSize}>
                                    {t('people.change')}
                                </Button>
                            )}
                        </div>
                    )}
                </div>
            </div>
        </article>
    );
}

function WishCard({ one, most, again }: { one: Wish; most: Three; again: () => void }) {
    const { t } = useWords();
    const [asking, setAsking] = useState(false);
    const [busy, setBusy] = useState(false);
    const drop = async () => {
        setBusy(true);
        try {
            await http.delete(`${PEOPLE}/wishes/${one.id}`);
            setAsking(false);
        } catch (error) {
            toast.error(why(error));
        }
        setBusy(false);
        again();
    };
    const over = one.status === 'failed' || one.status === 'refused';
    return (
        <article className='creat-card'>
            <World small scene={sceneOf(one, one.name)} seed={String(one.id)} mood={over ? 'night' : 'dawn'} size={one.size} most={most} />
            <div className='creat-card-body'>
                <div>
                    <h2>
                        <bdi>{one.name}</bdi>
                    </h2>
                    <Quiet>
                        <bdi>{one.game}</bdi>
                    </Quiet>
                </div>
                <p className='creat-state'>
                    <Dot tone={over ? 'bad' : 'wait'} />
                    <span>{t(`step.${one.status}`)}</span>
                </p>
                {one.problem && <Quiet>{one.problem}</Quiet>}
                {one.note && <p className='creat-pre'>{one.note}</p>}
                {over && <Quiet>{t('wish.nothing_left')}</Quiet>}
                {one.status !== 'making' && (
                    <div className='creat-card-end'>
                        <Button isSecondary isLoading={busy} onClick={() => (over ? void drop() : setAsking(true))}>
                            {t(over ? 'wish.clear' : 'wish.drop')}
                        </Button>
                    </div>
                )}
            </div>
            {asking && (
                <Ask
                    title={t('wish.drop')}
                    busy={busy}
                    onClose={() => setAsking(false)}
                    footer={
                        <>
                            <Button.Text onClick={() => setAsking(false)}>{t('cancel')}</Button.Text>
                            <Button isLoading={busy} onClick={() => void drop()}>
                                {t('wish.drop')}
                            </Button>
                        </>
                    }
                >
                    <p>{t('wish.drop_text', { name: one.name })}</p>
                </Ask>
            )}
        </article>
    );
}
