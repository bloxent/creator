import { memo, useMemo } from 'react';
import type { Three } from './api';
import { H, world, type Ink, type Scene } from './world/draw';
import { anyOf, guess } from './world/pick';

export type Mood = 'day' | 'dawn' | 'dusk' | 'night';
export const moodOf = (state: string | null | undefined): Mood => (state === 'running' ? 'day' : state === 'starting' ? 'dawn' : state === 'stopping' || !state ? 'dusk' : 'night');
/** The landscape the owner has chosen, the one that fits the game, or any that stays the same. */
export const sceneOf = (one: { scene: string | null; guess: string[] }, id: string): Scene => (one.scene as Scene | null) ?? guess(one.guess) ?? anyOf(id);

const W = 560;
const color = (ink: Ink) => (typeof ink === 'number' ? `color-mix(in oklab, var(--near) ${ink}%, var(--sky))` : `var(--${ink})`);

/** Between the smallest and the largest somebody can have, so that a step at the lower end can be seen as well. */
export const part = (much: number, most: number) => (most <= 0 ? 0 : Math.min(1, Math.sqrt(Math.max(0, much) / most)));

/**
 * A piece of land that is as large as the server: memory makes it wider, disk makes the ground below it deeper, and the processor lifts the sun.
 * The drawings and, when Roost is there, the colours are the ones of Roost, so the same server has the same landscape everywhere.
 */
export const World = memo(function World({ scene, seed, mood = 'day', size, most, small }: { scene: Scene; seed: string; mood?: Mood; size: Three; most: Three; small?: boolean }) {
    const shapes = useMemo(() => world(scene, seed, W), [scene, seed]);
    const own = { '--wide': part(size.memory, most.memory), '--deep': part(size.disk, most.disk), '--high': part(size.cpu, most.cpu) } as React.CSSProperties;
    return (
        <div className='creat-world' data-small={small || undefined} style={own} aria-hidden>
            <div className='creat-piece'>
                <svg className='roost-world creat-land' data-scene={scene} data-mood={mood} viewBox={`0 0 ${W} ${H}`} preserveAspectRatio='xMidYMax slice'>
                    {shapes.map((shape, place) =>
                        shape.line ? (
                            <path key={place} d={shape.d} fill='none' stroke={color(shape.ink)} strokeWidth={shape.line} strokeLinecap='round' strokeLinejoin='round' opacity={shape.see} />
                        ) : (
                            <path key={place} d={shape.d} fill={color(shape.ink)} opacity={shape.see} data-sun={shape.ink === 'sun' || undefined} />
                        )
                    )}
                </svg>
                <div className='roost-world creat-land creat-ground' data-scene={scene} data-mood={mood}>
                    <span />
                    <span />
                    <span />
                </div>
            </div>
        </div>
    );
});
