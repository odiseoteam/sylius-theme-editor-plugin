import { beforeEach, describe, expect, it } from 'vitest';
import { nodeAt, rangeOf, readMarkers } from '../../assets/shop/theme-editor/markers.js';

describe('markers', () => {
    beforeEach(() => {
        document.body.innerHTML = `
            <!--te-hook:page-->
            <!--te-node:page|hero--><section id="hero">
                <!--te-node:page|hero|group--><div id="group"><!--te-node:page|hero|title--><h2 id="title">Hi</h2><!--/te-node:page|hero|title--></div><!--/te-node:page|hero|group-->
            </section><!--/te-node:page|hero-->
            <!--/te-hook:page-->
            <!--te-node:page|broken--><p id="broken">No end</p>
            <footer id="footer"></footer>`;
    });

    it('reads nested markers', () => {
        const { nodes, hooks } = readMarkers(document.body);

        expect([...nodes.keys()]).toEqual(['page|hero', 'page|hero|group', 'page|hero|title']);
        expect([...hooks.keys()]).toEqual(['page']);
        expect(rangeOf(nodes.get('page|hero|title')).toString()).toBe('Hi');
    });

    it('returns the deepest node that contains an element', () => {
        const { nodes } = readMarkers(document.body);

        expect(nodeAt(nodes, document.getElementById('title'))).toBe('page|hero|title');
        expect(nodeAt(nodes, document.getElementById('group'))).toBe('page|hero|group');
        expect(nodeAt(nodes, document.getElementById('hero'))).toBe('page|hero');
        expect(nodeAt(nodes, document.getElementById('footer'))).toBeNull();
    });

    it('ignores a marker whose end is missing', () => {
        const { nodes } = readMarkers(document.body);

        expect(nodes.has('page|broken')).toBe(false);
        expect(nodeAt(nodes, document.getElementById('broken'))).toBeNull();
    });

    it('has no range once its part of the page is gone', () => {
        const { nodes } = readMarkers(document.body);
        const entry = nodes.get('page|hero');
        entry.end.remove();

        expect(rangeOf(entry)).toBeNull();
    });
});
