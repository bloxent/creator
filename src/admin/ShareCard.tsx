import { Button, Checkbox, http, Input, NumberInput, Select, Switch, toast } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { ADMIN, AMOUNTS, get, why, type Kind, type Limits } from '../api';
import { Ask, Choices, Field, Much, Pending, Quiet, Wrong } from '../parts';
import { useWords } from '../words';
import { sharesQuery, type ShareRow, type SharesPage } from './Shares';

type Draft = Omit<ShareRow, 'id' | 'over'>;
const FIRST: Limits = { memory: 4096, cpu: 200, disk: 10_240, servers: 2, databases: 1, backups: 2, ports: 0 };
const dayOf = (at: number | null) => (at === null ? '' : new Date(at * 1000 - new Date(at * 1000).getTimezoneOffset() * 60_000).toISOString().slice(0, 10));
/** The end of that day, where the owner is. */
const endOf = (day: string) => (day ? Math.floor(new Date(`${day}T23:59:59`).getTime() / 1000) : null);

export default function ShareCard({ id, start, onClose }: { id: number | null; start?: { kind: Kind; of: number; name: string; amounts: Limits }; onClose: () => void }) {
    const { data, error, refetch } = useQuery(sharesQuery);
    const { t } = useWords();
    if (!data) {
        return (
            <Ask title={t('shares.new')} onClose={onClose} footer={<Button.Text onClick={onClose}>{t('cancel')}</Button.Text>}>
                <Pending error={error} again={() => void refetch()} />
            </Ask>
        );
    }
    return <Card page={data} share={data.shares.find((one) => one.id === id) ?? null} start={start} onClose={onClose} />;
}

function Card({ page, share, start, onClose }: { page: SharesPage; share: ShareRow | null; start?: { kind: Kind; of: number; name: string; amounts: Limits }; onClose: () => void }) {
    const { t } = useWords();
    const client = useQueryClient();
    const [step, setStep] = useState(0);
    const taken = (kind: Kind) => page.shares.some((one) => one.kind === kind && one.id !== share?.id);
    const [now, setNow] = useState<Draft>(() => share ?? { kind: start?.kind ?? (taken('all') ? 'person' : 'all'), of: start?.of ?? 0, name: start?.name ?? null, games: [], days: 30, ends_at: null, after: 'keep', delete_days: 14, amounts: start && Object.values(start.amounts).some((one) => one !== 0) ? start.amounts : FIRST });
    const [busy, setBusy] = useState('');
    const [trouble, setTrouble] = useState('');
    const [ending, setEnding] = useState(false);
    const set = (some: Partial<Draft>) => setNow((before) => ({ ...before, ...some }));
    const act = async (what: string, work: () => Promise<void>) => {
        setBusy(what);
        setTrouble('');
        try {
            await work();
            void client.invalidateQueries({ queryKey: ['creat-admin'] });
            void client.invalidateQueries({ queryKey: ['creat'] });
            onClose();
        } catch (error) {
            setTrouble(why(error));
            setBusy('');
        }
    };
    const save = () =>
        act('save', async () => {
            const { name: _name, ...sent } = { ...now, days: now.kind === 'new' ? now.days : null, delete_days: now.after === 'delete' ? now.delete_days : null };
            const body = Object.fromEntries(Object.entries(sent).filter(([key]) => ['kind', 'of', 'amounts', 'games', 'days', 'ends_at', 'after', 'delete_days', 'mark'].includes(key)));
            await (share ? http.put(`${ADMIN}/shares/${share.id}`, body) : http.post(`${ADMIN}/shares`, body));
            toast.success(t('saved'));
        });
    const steps = ['who', 'much', 'end'] as const;
    const odd = AMOUNTS.filter((what) => Number.isNaN(now.amounts[what]));
    const ready = odd.length === 0 && (now.kind === 'person' || now.kind === 'role' ? now.of > 0 : true);
    const back = () => {
        // What is no number is not taken along.
        if (odd.length > 0) set({ amounts: { ...now.amounts, ...Object.fromEntries(odd.map((what) => [what, (share?.amounts ?? start?.amounts ?? FIRST)[what]])) } });
        setStep(step - 1);
    };
    if (ending) {
        return (
            <Ask
                title={t('shares.remove')}
                busy={busy !== ''}
                onClose={onClose}
                footer={
                    <>
                        <Button.Text onClick={() => setEnding(false)}>{t('back')}</Button.Text>
                        <Button.Danger isLoading={busy === 'drop'} onClick={() => void act('drop', async () => void (await http.delete(`${ADMIN}/shares/${share!.id}`)))}>
                            {t('shares.remove')}
                        </Button.Danger>
                    </>
                }
            >
                <p>{t('shares.remove_text')}</p>
                <Wrong>{trouble}</Wrong>
            </Ask>
        );
    }
    return (
        <Ask
            wide
            title={t(share ? 'shares.change' : 'shares.new')}
            busy={busy !== ''}
            onClose={onClose}
            footer={
                <>
                    <Button.Text onClick={() => (step === 0 ? onClose() : back())}>{t(step === 0 ? 'cancel' : 'back')}</Button.Text>
                    {step < 2 && (share || step > 0) && (
                        <Button isSecondary isLoading={busy === 'save'} disabled={!ready} onClick={() => void save()}>
                            {t('save')}
                        </Button>
                    )}
                    <Button isLoading={busy === 'save'} disabled={!ready} onClick={() => (step === 2 ? void save() : setStep(step + 1))}>
                        {t(step === 2 ? 'save' : 'next')}
                    </Button>
                </>
            }
        >
            <div className='creat-steps' role='img' aria-label={t('make.step', { now: step + 1, all: 3 })}>
                {steps.map((one, at) => (
                    <span key={one} data-on={at <= step || undefined} />
                ))}
            </div>
            {step === 0 && (
                <>
                    <Choices
                        label={t('shares.who')}
                        now={now.kind}
                        onChange={(kind) => set({ kind, of: 0, name: null })}
                        columns
                        all={(['all', 'new', 'role', 'person'] as const).filter((kind) => (kind === 'role' ? page.staff || now.kind === 'role' : kind === 'person' || !taken(kind))).map((kind) => ({ id: kind, name: t(`shares.kind_${kind}`), text: t(`shares.kind_${kind}_text`) }))}
                    />
                    {!page.staff && <Quiet>{t('shares.with_staff')}</Quiet>}
                    {now.kind === 'person' && <Find name={now.name} onFind={(of, name) => set({ of, name })} />}
                    {now.kind === 'role' && (
                        <Field label={t('shares.role')}>{(id) => <Select id={id} value={now.of} options={[...(now.of === 0 ? [{ value: 0, label: '-' }] : []), ...page.roles.map((one) => ({ value: one.id, label: one.name }))]} onChange={(value) => set({ of: Number(value) })} />}</Field>
                    )}
                    {now.kind === 'new' && (
                        <Field label={t('shares.new_days')} help={t('shares.new_days_help')}>
                            {(id) => <NumberInput id={id} min={1} max={3650} value={now.days ?? 30} onValueChange={(days) => set({ days: days ?? 30 })} />}
                        </Field>
                    )}
                </>
            )}
            {step === 1 && (
                <>
                    <Quiet>{t(page.mode === 'running' ? 'shares.much_running' : 'shares.much')}</Quiet>
                    <div className='creat-fields'>
                        {AMOUNTS.map((what) => (
                            <Field key={what} label={t(`what.${what}`)}>
                                {(id) => <Much id={id} free what={what === 'memory' || what === 'disk' || what === 'cpu' ? what : 'count'} value={now.amounts[what]} onChange={(value) => set({ amounts: { ...now.amounts, [what]: value } })} />}
                            </Field>
                        ))}
                    </div>
                    <Quiet>{t('shares.empty')}</Quiet>
                    {page.games.length > 0 && (
                        <fieldset className='creat-field'>
                            <legend className='creat-label'>{t('shares.games')}</legend>
                            <Quiet>{t('shares.games_help')}</Quiet>
                            <div className='creat-ticks'>
                                {page.games.map((one) => (
                                    <label key={one.id} className='creat-tick'>
                                        <Checkbox checked={now.games.includes(one.id)} onChange={(yes) => set({ games: yes ? [...now.games, one.id] : now.games.filter((other) => other !== one.id) })} />
                                        <bdi>{one.name}</bdi>
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                    )}
                </>
            )}
            {step === 2 && (
                <>
                    <Switch checked={now.ends_at !== null} onChange={(yes) => set(yes ? { ends_at: Math.floor(Date.now() / 1000) + 30 * 86_400 } : { ends_at: null, after: 'keep' })} label={t('shares.has_end')} description={t('shares.has_end_help')} controlPosition='end' />
                    {now.ends_at !== null && (
                        <>
                            <Field label={t('shares.last_day')}>{(id) => <Input id={id} type='date' value={dayOf(now.ends_at)} onChange={(event) => endOf(event.target.value) && set({ ends_at: endOf(event.target.value) })} />}</Field>
                            <Choices label={t('shares.after')} now={now.after === 'delete' ? 'stop' : now.after} onChange={(after) => set({ after })} all={(['keep', 'stop'] as const).map((one) => ({ id: one, name: t(`shares.after_${one}`), text: t(`shares.after_${one}_text`) }))} />
                            {now.after !== 'keep' && <Switch checked={now.after === 'delete'} onChange={(yes) => set({ after: yes ? 'delete' : 'stop', delete_days: now.delete_days ?? 14 })} label={t('shares.after_delete')} description={t('shares.after_delete_text')} controlPosition='end' />}
                            {now.after === 'delete' && <Field label={t('shares.delete_days')}>{(id) => <NumberInput id={id} min={1} max={365} value={now.delete_days ?? 14} onValueChange={(days) => set({ delete_days: days ?? 14 })} />}</Field>}
                            <Quiet>{t('shares.after_note')}</Quiet>
                        </>
                    )}
                    {share && (
                        <Button isSecondary onClick={() => setEnding(true)}>
                            {t('shares.remove')}
                        </Button>
                    )}
                </>
            )}
            <Wrong>{trouble}</Wrong>
        </Ask>
    );
}

/** One person by name. */
function Find({ name, onFind }: { name: string | null; onFind: (id: number, name: string) => void }) {
    const { t } = useWords();
    const [what, setWhat] = useState('');
    const { data } = useQuery({ queryKey: ['creat-admin', 'find', what.trim()], enabled: what.trim().length > 0, queryFn: () => get<{ people: { id: number; name: string }[] }>(`${ADMIN}/people`, { what: what.trim(), page: 1 }), staleTime: 30_000 });
    return (
        <>
            <Field label={t('shares.person')} help={name ? t('shares.chosen', { name }) : t('shares.person_help')}>
                {(id) => <Input id={id} type='search' autoComplete='off' value={what} onChange={(event) => setWhat(event.target.value)} />}
            </Field>
            {what.trim() !== '' && (
                <ul className='creat-list creat-scroll'>
                    {data?.people.map((one) => (
                        <li key={one.id}>
                            <button
                                type='button'
                                className='creat-row creat-short'
                                onClick={() => {
                                    onFind(one.id, one.name);
                                    setWhat('');
                                }}
                            >
                                <bdi>{one.name}</bdi>
                            </button>
                        </li>
                    ))}
                    {data?.people.length === 0 && <li className='creat-row creat-short'>{t('people_admin.none')}</li>}
                </ul>
            )}
        </>
    );
}
