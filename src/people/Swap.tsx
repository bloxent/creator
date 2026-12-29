import { Button, Checkbox, http, toast } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { get, SERVER, why, type Room } from '../api';
import { Ask, Pending, Quiet, Wrong } from '../parts';
import { useWords } from '../words';

/** A server does not fit beside those that run: which of them may go off? */
export default function Swap({ id, name, onClose, onDone }: { id: string; name: string; onClose: () => void; onDone: () => void }) {
    const { t, much } = useWords();
    const { data, error, refetch } = useQuery({ queryKey: ['creat', 'room', id], queryFn: () => get<Room>(`${SERVER(id)}/room`), staleTime: 0, gcTime: 0 });
    const [own, setOwn] = useState<string[] | null>(null);
    const [busy, setBusy] = useState(false);
    const [trouble, setTrouble] = useState('');
    const choice = data?.servers.filter((one) => one.can) ?? [];
    const enough = (ids: string[]) => {
        const some = choice.filter((one) => ids.includes(one.id));
        return !!data && some.reduce((sum, one) => sum + one.memory, 0) >= data.memory && some.reduce((sum, one) => sum + one.cpu, 0) >= data.cpu;
    };
    // The one that is just large enough is proposed; the person decides.
    const first = [...choice].sort((a, b) => a.memory - b.memory).find((one) => enough([one.id]));
    const chosen = own ?? (first ? [first.id] : []);
    const go = async () => {
        setBusy(true);
        setTrouble('');
        try {
            await http.post(`${SERVER(id)}/start`, { stop: data?.fits ? [] : chosen });
            toast.success(t(data?.fits ? 'started' : 'swap.done', { name }));
            onDone();
            onClose();
        } catch (cause) {
            setTrouble(why(cause));
            setBusy(false);
            void refetch();
        }
    };
    const can = !!data && (data.fits || (choice.length > 0 && enough(choice.map((one) => one.id)) && ['full_memory', 'full_cpu'].includes(data.word ?? '')));
    const names = choice.filter((one) => chosen.includes(one.id)).map((one) => one.name ?? '');
    return (
        <Ask
            title={t('swap.title', { name })}
            busy={busy}
            kept
            onClose={onClose}
            footer={
                <>
                    <Button.Text onClick={onClose}>{t(can ? 'cancel' : 'close')}</Button.Text>
                    {can && (
                        <Button isLoading={busy} disabled={!data.fits && !enough(chosen)} onClick={() => void go()}>
                            {t(data.fits ? 'start' : 'swap.go')}
                        </Button>
                    )}
                </>
            }
        >
            {!data ? (
                <Pending error={error} again={() => void refetch()} />
            ) : data.fits ? (
                <p>{t('swap.fits')}</p>
            ) : (
                <>
                    <p>{data.message}</p>
                    {can ? (
                        <fieldset className='creat-field'>
                            <legend className='creat-label'>{t('swap.which')}</legend>
                            {choice.map((one) => (
                                <label key={one.id} className='creat-tick'>
                                    <Checkbox checked={chosen.includes(one.id)} onChange={(yes) => setOwn(yes ? [...chosen, one.id] : chosen.filter((other) => other !== one.id))} />
                                    <span>
                                        <bdi className='creat-strong'>{one.name}</bdi>
                                        <span className='creat-quiet creat-block'>{t('swap.gives', { memory: much('memory', one.memory), cpu: much('cpu', one.cpu) })}</span>
                                    </span>
                                </label>
                            ))}
                            <Quiet>{enough(chosen) ? t('swap.safe') : t('swap.more')}</Quiet>
                        </fieldset>
                    ) : (
                        data.servers.length > 0 && ['full_memory', 'full_cpu'].includes(data.word ?? '') && <Quiet>{t('swap.not_yours')}</Quiet>
                    )}
                    {names.length > 0 && can && <Quiet>{t('swap.players')}</Quiet>}
                </>
            )}
            <Wrong>{trouble}</Wrong>
        </Ask>
    );
}
