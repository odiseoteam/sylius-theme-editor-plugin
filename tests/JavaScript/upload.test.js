import { afterEach, describe, expect, it, vi } from 'vitest';
import { Api, RequestError } from '../../assets/admin/theme-editor/api.js';
import { uploadProblem } from '../../assets/admin/theme-editor/fields/image.js';

const MB = 1024 * 1024;

describe('image upload', () => {
    const t = (key) => `${key} {limit}`;
    const problem = (error, size, limit = 5 * MB) => uploadProblem({ t, config: { mediaMaxSize: limit } }, error, size);

    afterEach(() => vi.unstubAllGlobals());

    it('a file over the limit is told with the real limit, before sending it', () => {
        expect(problem(null, 6 * MB)).toBe('image_too_large 5 MB');
        expect(problem(null, 3 * MB, 2.5 * MB)).toBe('image_too_large 2.5 MB');
        expect(problem(null, 600 * 1024, 512 * 1024)).toBe('image_too_large 512 KB');
        expect(problem(null, 5 * MB)).toBeNull();
    });

    it('a 413 from the web server, with an HTML body, is reported as too large', async () => {
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response('<html>413 Request Entity Too Large</html>', { status: 413, headers: { 'Content-Type': 'text/html' } })));

        const error = await new Api({ csrf: 'token', media: '/media' }).upload(new Blob(['x'])).catch((reason) => reason);

        expect(problem(error, 3 * MB)).toBe('image_server_limit 5 MB');
    });

    it('tells a file that is not an image from a server that failed', () => {
        expect(problem(new RequestError(400), MB)).toBe('image_invalid 5 MB');
        expect(problem(new RequestError(500), MB)).toBe('image_upload_failed 5 MB');
        expect(problem(new TypeError('Failed to fetch'), MB)).toBe('image_upload_failed 5 MB');
    });
});
