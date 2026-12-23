// @vitest-environment happy-dom
import { lazy, Suspense } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { StepBoundary } from '@/guest/step-boundary';
import { mount, unmount } from '@/shell/test-support';

afterEach(unmount);

describe('StepBoundary', () => {
    it('replaces only the step with a message when its chunk fails to load (m427)', async () => {
        vi.spyOn(console, 'error').mockImplementation(() => {});
        const Broken = lazy(() => Promise.reject(new Error('chunk')));

        mount(
            <div>
                <p>{'reste utilisable'}</p>
                <StepBoundary message="Étape indisponible">
                    <Suspense fallback={null}>
                        <Broken />
                    </Suspense>
                </StepBoundary>
            </div>,
        );

        await vi.waitFor(() =>
            expect(document.body.textContent).toContain('Étape indisponible'),
        );
        expect(document.body.textContent).toContain('reste utilisable');
    });
});
