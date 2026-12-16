import { Controller } from '@hotwired/stimulus';
import { Editor } from '../theme-editor/editor.js';

/** Connects the theme editor to its page. The editor itself knows nothing about Stimulus. */
export default class extends Controller {
    static values = { config: Object };

    connect() {
        document.querySelector('[data-te-missing]')?.remove();
        this.element.hidden = false;
        this.editor = new Editor(this.element, this.configValue);
        this.editor.load();
    }

    disconnect() {
        this.editor.disconnect();
    }
}
