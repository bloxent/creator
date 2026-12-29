import { Button, http, Input, NumberInput, toast } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { EXTRAS, get, SERVER, THREE, why, type Limits, type Mode, type Size, type Three } from '../api';
import { Ask, Field, Pending, Quiet, Wrong, Go } from '../parts';
import { useWords } from '../words';
import { World } from '../World';
import type { Scene } from '../world/draw';
import Slider from './Slider';

interface Form {
    size: Size;
    least: Three;
    most: Three;
    taken: { disk: number | null; databases: number; backups: number; ports: number };
    left: Limits;
    split: boolean;
    open: boolean;
}

/** Another size, another game, or the end of a server. */
export default function SizeCard({ id, name, look, mode, mayResize, mayDelete, maySwitch, onClose, onDone }: { id: string; name: string; look: { scene: Scene; seed: string }; mode: Mode; mayResize: boolean; mayDelete: boolean; maySwitch?: boolean; onClose: () => void; onDone: (gone: boolean) => void }) {
    const { t, much } = useWords();
    const client = useQueryClient();
    const [ending, setEnding] = useState(!mayResize);
    const { data, error, refetch } = useQuery({ queryKey: ['creat', 'size', id], queryFn: () => get<Form>(`${SERVER(id)}/size`), staleTime: 0, gcTime: 0, refetchOnWindowFocus: false });
    const [own, setOwn] = useState<Partial<Size>>({});
    const [typed, setTyped] = useState('');
    const [busy, setBusy] = useState(false);
    const [trouble, setTrouble] = useState('');
    const now = data && { ...data.size, ...own };
    const changed = !!data && [...THREE, ...EXTRAS].some((what) => now![what] !== data.size[what]);
    const save = async () => {
        setBusy(true);
        setTrouble('');
        try {
            await http.put(`${SERVER(id)}/size`, { size: own });
            toast.success(t('size.saved'));
            void client.invalidateQueries({ queryKey: ['creat'] });
            onDone(false);
            onClose();
        } catch (cause) {
            setTrouble(why(cause));
            setBusy(false);
        }
    };
    const remove = async () => {
        setBusy(true);
        setTrouble('');
        try {
            await http.delete(SERVER(id), { data: { name: typed } });
            toast.success(t('size.deleted', { name }));
            // There is nothing to ask about it any more.
            client.removeQueries({ queryKey: ['creat', 'size', id] });
            onDone(true);
            onClose();
        } catch (cause) {
            setTrouble(why(cause));
            setBusy(false);
        }
    };
    if (ending) {
        return (
            <Ask
                kept
                title={t('delete.title')}
                busy={busy}
                onClose={onClose}
                footer={
                    <>
                        <Button.Text onClick={() => (mayResize ? setEnding(false) : onClose())}>{t(mayResize ? 'back' : 'cancel')}</Button.Text>
                        <Button.Danger isLoading={busy} disabled={typed.trim() !== name.trim()} onClick={() => void remove()}>
                            {t('delete.go')}
                        </Button.Danger>
                    </>
                }
            >
                <p>{t('delete.text')}</p>
                <Field label={t('delete.type', { name })}>{(field) => <Input id={field} autoComplete='off' value={typed} onChange={(event) => setTyped(event.target.value)} />}</Field>
                <Wrong>{trouble}</Wrong>
            </Ask>
        );
    }
    return (
        <Ask
            wide
            title={t('size.title', { name })}
            busy={busy}
            kept={!changed}
            onClose={onClose}
            footer={
                <>
                    <Button.Text onClick={onClose}>{t('cancel')}</Button.Text>
                    <Button isLoading={busy} disabled={!changed} onClick={() => void save()}>
                        {t('save')}
                    </Button>
                </>
            }
        >
            {!data || !now ? (
                <Pending error={error} again={() => void refetch()} />
            ) : (
                <>
                    <World scene={look.scene} seed={look.seed} size={now} most={{ memory: Math.max(data.most.memory, 1), cpu: Math.max(data.most.cpu, 1), disk: Math.max(data.most.disk, 1) }} />
                    {data.split ? (
                        <p>{t('size.split')}</p>
                    ) : (
                        <>
                            {THREE.map((what) => {
                                const left = data.left[what];
                                // Whoever has more than the share by now keeps it, and can only go down.
                                const most = Math.max(data.size[what], Math.min(data.most[what], left ?? data.most[what]));
                                return data.size[what] === 0 ? null : (
                                    <Slider key={what} what={what} value={now[what]} least={data.least[what]} most={most} onChange={(value) => setOwn({ ...own, [what]: value })} help={what === 'disk' && data.taken.disk !== null ? t('size.taken', { much: much('disk', data.taken.disk) }) : undefined} />
                                );
                            })}
                            <div className='creat-fields' data-three>
                                {EXTRAS.map((what) => {
                                    const most = Math.max(data.size[what], Math.min(100, data.left[what] ?? 100));
                                    return most === 0 ? null : (
                                        <Field key={what} label={t(`what.${what}`)} help={data.taken[what] > 0 ? t('size.in_use', { much: data.taken[what] }) : undefined}>
                                            {(field) => <NumberInput id={field} min={0} max={most} value={now[what]} onValueChange={(value) => setOwn({ ...own, [what]: Math.max(0, Math.min(most, Math.round(value ?? 0))) })} />}
                                        </Field>
                                    );
                                })}
                            </div>
                            <Quiet>{t(mode === 'running' ? 'size.when_running' : 'size.when')}</Quiet>
                        </>
                    )}
                    {(mayDelete || maySwitch) && (
                        <div className='creat-buttons'>
                            {maySwitch && (
                                <Go isSecondary destination={{ extension: 'eggs', screen: 'main', params: { id } }}>
                                    {t('size.other_game')}
                                </Go>
                            )}
                            {mayDelete && (
                                <Button isSecondary onClick={() => setEnding(true)}>
                                    {t('delete.title')}
                                </Button>
                            )}
                        </div>
                    )}
                </>
            )}
            <Wrong>{trouble}</Wrong>
        </Ask>
    );
}
