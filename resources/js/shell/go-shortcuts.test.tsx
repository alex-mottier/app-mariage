// @vitest-environment happy-dom
import { act } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import {
    GoShortcutsHint,
    SEQUENCE_TIMEOUT_MS,
    isEditableTarget,
    useGoShortcuts,
} from './go-shortcuts';
import { mount, press, unmountNow } from './test-support';

const go = vi.fn();
const other = vi.fn();

function Harness() {
    const armed = useGoShortcuts({ m: go, '1': other });

    return (
        <>
            <input aria-label="champ" />
            <GoShortcutsHint visible={armed} keys={['M mes mariages']} />
        </>
    );
}

beforeEach(() => {
    vi.useFakeTimers();
    go.mockClear();
    other.mockClear();
    mount(<Harness />);
});
afterEach(() => {
    unmountNow();
    vi.useRealTimers();
});

describe('G then… shortcuts', () => {
    it('runs the action of the second key, and shows the help in between', () => {
        press(document.body, 'g');

        expect(
            document.querySelector('[role="status"]')?.textContent,
        ).toContain('G puis');

        press(document.body, 'm');

        expect(go).toHaveBeenCalledTimes(1);
        expect(document.querySelector('[role="status"]')).toBeNull();
    });

    it('works with digits and ignores the case of the keys', () => {
        press(document.body, 'G');
        press(document.body, '1');

        expect(other).toHaveBeenCalledTimes(1);
    });

    it('does nothing for a second key alone, or after the delay', () => {
        press(document.body, 'm');
        press(document.body, 'g');
        act(() => {
            vi.advanceTimersByTime(SEQUENCE_TIMEOUT_MS + 10);
        });
        press(document.body, 'm');

        expect(go).not.toHaveBeenCalled();
        expect(document.querySelector('[role="status"]')).toBeNull();
    });

    it('is cancelled by Escape or by an unknown key', () => {
        press(document.body, 'g');
        press(document.body, 'Escape');
        press(document.body, 'm');
        press(document.body, 'g');
        press(document.body, 'x');
        press(document.body, 'm');

        expect(go).not.toHaveBeenCalled();
    });

    it('is ignored while typing in a field', () => {
        const input = document.querySelector('input')!;
        input.focus();

        press(input, 'g');
        press(input, 'm');

        expect(go).not.toHaveBeenCalled();
        expect(isEditableTarget(input)).toBe(true);
        expect(isEditableTarget(document.body)).toBe(false);
    });

    it('is ignored with a modifier (the browser keeps Ctrl and Cmd) and while a dialog is open', () => {
        press(document.body, 'g', { ctrlKey: true });
        press(document.body, 'm');
        expect(go).not.toHaveBeenCalled();

        const dialog = document.createElement('div');
        dialog.setAttribute('role', 'dialog');
        dialog.setAttribute('data-state', 'open');
        document.body.append(dialog);
        press(document.body, 'g');
        press(document.body, 'm');
        dialog.remove();

        expect(go).not.toHaveBeenCalled();
    });

    it('removes its listener on unmount', () => {
        unmountNow();
        press(document.body, 'g');
        press(document.body, 'm');

        expect(go).not.toHaveBeenCalled();
    });
});
