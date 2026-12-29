import { Button } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { ADMIN, get, why, type Mode } from '../api';
import type { AdminTab } from '../Admin';
import { Dot, Pending, Quiet } from '../parts';
import { Bar } from '../ShareBars';
import { useWords } from '../words';

interface NodeRow {
    id: number;
    name: string;
    servers: number;
    away: boolean;
    memory: number | null;
    disk: number | null;
    promised: { memory: number; disk: number; cpu: number };
    running: number | null;
    free: number;
}
interface Says {
    nodes: NodeRow[];
    mode: Mode;
    open: boolean;
    promise: number;
    games: number;
    shares: number;
    servers: number;
    people: number;
    waiting: number;
    running: number;
    could: { memory: number | null; disk: number | null };
    endless: Record<string, string> | never[];
    righted: number;
    stuck: { id: number; name: string }[];
}

export default function Overview({ open }: { open: (tab: AdminTab) => void }) {
    const { t, number, much, names } = useWords();
    const { data, error, refetch } = useQuery({ queryKey: ['creat-admin', 'overview'], queryFn: () => get<Says>(ADMIN), refetchInterval: 20_000 });
    if (!data) return <Pending error={error} again={() => void refetch()} />;
    const all = (what: 'memory' | 'disk') => (data.nodes.some((one) => one[what] === null) ? null : data.nodes.reduce((sum, one) => sum + one[what]!, 0));
    const [memory, disk] = [all('memory'), all('disk')];
    const endless = Object.values(data.endless);
    // What everybody together could take, against what is there: said before it happens.
    const warnings = [
        data.could.memory === null || data.could.disk === null ? t('warn.no_limit') : null,
        memory !== null && data.could.memory !== null && data.could.memory > memory ? t(data.mode === 'running' ? 'warn.memory_running' : 'warn.memory', { could: much('memory', data.could.memory), there: much('memory', memory) }) : null,
        disk !== null && data.could.disk !== null && data.could.disk > disk ? t('warn.disk', { could: much('disk', data.could.disk), there: much('disk', disk) }) : null,
        data.mode === 'running' && data.promise > 100 ? t('warn.promise', { percent: number(data.promise) }) : null,
        endless.length ? t('warn.endless', { names: names(endless) }) : null,
        data.righted > 0 ? t('warn.righted', { count: data.righted }) : null,
        data.stuck.length ? t('warn.stuck', { names: names(data.stuck.map((one) => one.name)) }) : null,
        data.nodes.some((one) => !one.away && one.free === 0) ? t('warn.ports', { names: names(data.nodes.filter((one) => !one.away && one.free === 0).map((one) => one.name)) }) : null,
    ].filter(Boolean);
    const todo = [data.games === 0 ? (['games', 'overview.no_games'] as const) : null, data.shares === 0 ? (['shares', 'overview.no_shares'] as const) : null, !data.open ? (['settings', 'overview.closed'] as const) : null, data.waiting > 0 ? (['wishes', 'overview.waiting'] as const) : null].filter((one) => one !== null);
    return (
        <>
            {todo.map(([tab, word]) => (
                <div key={word} className='creat-box creat-line'>
                    <span className='creat-state'>
                        <Dot tone='wait' />
                        <span>{t(word)}</span>
                    </span>
                    <Button isSecondary onClick={() => open(tab)}>
                        {t(`admin.${tab}`)}
                    </Button>
                </div>
            ))}
            <div className='creat-numbers'>
                {(['servers', 'people', 'games', ...(data.mode === 'running' ? (['running'] as const) : [])] as const).map((what) => (
                    <div key={what} className='creat-number'>
                        <span className='creat-quiet'>{t(`overview.${what}`)}</span>
                        <b>{number(data[what])}</b>
                    </div>
                ))}
            </div>
            {warnings.length > 0 && (
                <section className='creat-box'>
                    <h2>{t('warn.title')}</h2>
                    <ul className='creat-stack creat-warn'>
                        {warnings.map((one) => (
                            <li key={one} className='creat-state'>
                                <Dot tone='wait' />
                                <span>{one}</span>
                            </li>
                        ))}
                    </ul>
                </section>
            )}
            <div className='creat-two'>
                {data.nodes.map((one) => (
                    <NodeCard key={one.id} one={one} mode={data.mode} />
                ))}
            </div>
            <section className='creat-box'>
                <h2>{t('door.title')}</h2>
                <p className='creat-quiet'>{t(data.mode === 'running' ? 'door.running' : 'door.strict')}</p>
                {data.mode === 'running' && (
                    <>
                        <p className='creat-quiet'>{t('door.held')}</p>
                        <p className='creat-quiet'>{t('door.noticed')}</p>
                    </>
                )}
            </section>
        </>
    );
}

function NodeCard({ one, mode }: { one: NodeRow; mode: Mode }) {
    const { t, much } = useWords();
    // Asked by itself: a node that does not answer holds nothing else.
    const { data, isLoading, error } = useQuery({ queryKey: ['creat-admin', 'real', one.id], queryFn: () => get<{ memory: number | null; cpu?: number | null; used?: number; disk?: number; on?: number }>(`${ADMIN}/nodes/${one.id}`), staleTime: 15_000 });
    const line = (what: 'memory' | 'disk') => (
        <Bar name={t(`what.${what}`)} taken={one.promised[what]} limit={one[what]}>
            {one[what] === null ? t('node.endless', { much: much(what, one.promised[what]) }) : t('node.promised', { much: much(what, one.promised[what]), limit: much(what, one[what]) })}
        </Bar>
    );
    return (
        <section className='creat-box'>
            <div className='creat-line'>
                <h2>
                    <bdi>{one.name}</bdi>
                </h2>
                <Quiet>{one.away ? t('node.away') : t('node.servers', { count: one.servers })}</Quiet>
            </div>
            <div className='creat-bars'>
                {line('memory')}
                {mode === 'running' && one.running !== null && one.memory !== null && (
                    <Bar name={t('node.running')} taken={one.running} limit={one.memory}>
                        {t('node.promised', { much: much('memory', one.running), limit: much('memory', one.memory) })}
                    </Bar>
                )}
                {line('disk')}
            </div>
            <Quiet>
                {isLoading ? t('node.asking') : error ? why(error) : !data || data.memory === null ? t('node.silent') : t('node.real', { used: much('memory', data.used ?? 0), memory: much('memory', data.memory), disk: much('disk', data.disk ?? 0) })} {t('node.ports', { count: one.free })}
            </Quiet>
        </section>
    );
}
