import { Button, useCurrentServer, useCurrentServerUuid, usePanelNavigate } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { get, PEOPLE, SERVER, type Mode, type Share } from './api';
import { Dot, Has, Go } from './parts';
import { useOpen } from './plans';
import SizeCard from './people/SizeCard';
import Swap from './people/Swap';
import { useWords } from './words';
import { sceneOf } from './World';

interface Around {
    there: boolean;
    open?: boolean;
    mode: Mode;
    share: Share;
}
interface HereSays {
    there: boolean;
    mode: Mode;
    start: boolean;
    held: { word: string; message: string; at: number } | null;
    move: { status: 'stopping' | 'done' | 'failed'; at: number; problem: string | null } | null;
    own: boolean;
    resize: boolean;
    delete: boolean;
    switch: boolean;
    scene?: string | null;
    guess?: string[];
}

/** Above the servers: what is left of the share, and the way to a new one. */
export function Near() {
    const { t, dir, silent, much } = useWords();
    const { data } = useQuery({ queryKey: ['creat', 'near'], queryFn: () => get<Around>(`${PEOPLE}/near`), staleTime: 60_000 });
    if (silent || !data?.there) return null;
    const { limits, all } = data.share;
    const left = limits.servers === null ? null : Math.max(0, limits.servers - all.servers);
    if (!data.open && !data.share.ended) return null;
    return (
        <div dir={dir} className='creat-near'>
            <div className='creat-box creat-line'>
                <span>
                    {data.share.ended && !data.share.has ? t('near.over') : left === null ? t('near.free') : left === 0 ? t('near.full') : t('near.left', { count: left })}
                    {left !== 0 && limits.disk !== null && ` ${t('near.disk', { much: much('disk', Math.max(0, limits.disk - all.disk)) })}`}
                </span>
                <Go isSecondary destination={{ extension: 'creator', screen: 'people', ...(data.open && left !== 0 ? { search: { new: 1 } } : {}) }}>
                    {t(data.open && left !== 0 ? 'people.new' : 'near.look')}
                </Go>
            </div>
        </div>
    );
}

const useHere = () => {
    const uuid = useCurrentServerUuid();
    const { data } = useQuery({
        queryKey: ['creat', 'here', uuid],
        enabled: !!uuid,
        queryFn: () => get<HereSays>(`${SERVER(uuid!)}/here`),
        staleTime: 5_000,
        // Only what has a share is asked again: whether a start was held, and whether another server is on its way out.
        refetchInterval: ({ state }) => (!state.data?.there || !state.data.start ? false : state.data.move?.status === 'stopping' ? 3000 : state.data.mode === 'running' ? 12_000 : false),
    });
    return { uuid, data };
};

/** On the page of a server: why it did not start, and what can be done. */
export function Here() {
    const { t, dir, silent } = useWords();
    const client = useQueryClient();
    const { uuid, data } = useHere();
    const server = useCurrentServer();
    const [open, setOpen] = useState(false);
    if (silent || !uuid || !data?.there) return null;
    const moving = data.move?.status === 'stopping';
    const failed = data.move?.status === 'failed' && data.move.problem;
    if (!moving && !failed && !data.held && !open) return null;
    return (
        <div dir={dir} className='creat-near'>
            <div className='creat-box creat-line' role='status'>
                <span className='creat-state'>
                    <Dot tone={moving ? 'wait' : 'bad'} />
                    <span>{moving ? t('here.moving') : failed || `${t('held')} ${data.held?.message ?? ''}`}</span>
                </span>
                {!moving && data.mode === 'running' && data.held?.word !== 'share_over' && <Button onClick={() => setOpen(true)}>{t('here.room')}</Button>}
            </div>
            {open && <Swap id={uuid} name={server?.attributes.name ?? ''} onClose={() => setOpen(false)} onDone={() => void client.invalidateQueries({ queryKey: ['creat'] })} />}
        </div>
    );
}

/** In the settings of a server that was made here: its size, another game, its end. */
export function Settings() {
    const { t, dir, silent } = useWords();
    const { uuid, data } = useHere();
    const allowed = useOpen('creator', uuid);
    const server = useCurrentServer();
    const go = usePanelNavigate();
    const [open, setOpen] = useState<'' | 'size' | 'end'>('');
    if (silent || !uuid || !allowed || !data?.own || !server || (!data.resize && !data.delete)) return null;
    return (
        <div dir={dir} className='creat-near creat-after'>
            <div className='creat-box creat-line'>
                <div>
                    <h2>{t('settings.title')}</h2>
                    <Has size={{ memory: server.attributes.limits.memory, cpu: server.attributes.limits.cpu, disk: server.attributes.limits.disk }} />
                </div>
                <div className='creat-buttons'>
                    {data.delete && (
                        <Button isSecondary onClick={() => setOpen('end')}>
                            {t('delete.title')}
                        </Button>
                    )}
                    {data.resize && <Button onClick={() => setOpen('size')}>{t('people.change')}</Button>}
                </div>
            </div>
            {open && <SizeCard id={uuid} name={server.attributes.name} look={{ scene: sceneOf({ scene: data.scene ?? null, guess: data.guess ?? [] }, uuid), seed: uuid }} mode={data.mode} mayDelete={data.delete} mayResize={data.resize && open === 'size'} maySwitch={data.switch} onClose={() => setOpen('')} onDone={(gone) => gone && void go({ extension: 'creator', screen: 'people' })} />}
        </div>
    );
}
