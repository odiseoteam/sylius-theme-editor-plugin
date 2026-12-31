import { defineConfig } from 'vitepress'
import llmstxt, { copyOrDownloadAsMarkdownButtons } from 'vitepress-plugin-llms'

const site = 'https://docs.theme-editor.odiseo.io'
const demo = 'https://demo.theme-editor.odiseo.io'
const repository = 'https://github.com/odiseoteam/sylius-theme-editor-plugin'

const description = 'A visual theme editor for Sylius 2: move, hide and add sections on every page, change the logo, colors and fonts over the real shop, and publish from a draft.'

const llmsDetails = `
The plugin is \`odiseoteam/sylius-theme-editor-plugin\` (MIT). There is a live demo at ${demo}, with an MCP server at ${demo}/mcp/admin.

- To install it in a shop, follow "Installation" and check the result with the table at the end of its last step.
- To add sections, blocks, pages or styles, read "Extending" and then "Configuration reference".
- To change the design of a shop that already has it, connect over MCP: see "AI assistants".
`.trim()

export default defineConfig({
  title: 'Sylius Theme Editor',
  description,
  base: '/',
  cleanUrls: true,
  lastUpdated: true,
  sitemap: { hostname: site },
  markdown: {
    config: (md) => { md.use(copyOrDownloadAsMarkdownButtons) },
  },
  vite: {
    plugins: [
      // /llms.txt, /llms-full.txt and each page as Markdown.
      llmstxt({
        domain: site,
        injectLLMHint: false,
        customTemplateVariables: { description, details: llmsDetails },
      }),
    ],
  },
  head: [
    ['link', { rel: 'icon', type: 'image/svg+xml', href: '/favicon.svg' }],
    ['meta', { property: 'og:image', content: `${site}/theme-editor-og.png` }],
  ],

  themeConfig: {
    logo: '/logo.svg',
    search: { provider: 'local' },
    outline: [2, 3],

    nav: [
      { text: 'Getting started', link: '/introduction' },
      { text: 'For merchants', link: '/editing' },
      { text: 'For developers', link: '/extending' },
      { text: 'AI assistants', link: '/ai-assistants' },
      { text: 'Live demo', link: demo },
    ],

    sidebar: [
      {
        text: 'Getting started',
        items: [
          { text: 'Introduction', link: '/introduction' },
          { text: 'Installation', link: '/installation' },
          { text: 'First steps', link: '/first-steps' },
        ],
      },
      {
        text: 'For merchants',
        items: [
          { text: 'Editing a shop', link: '/editing' },
          { text: 'Theme settings', link: '/theme-settings' },
          { text: 'Content pages', link: '/content-pages' },
          { text: 'AI assistants', link: '/ai-assistants' },
        ],
      },
      {
        text: 'For developers',
        items: [
          { text: 'Extending', link: '/extending' },
          { text: 'Configuration reference', link: '/configuration' },
          { text: 'How it works', link: '/how-it-works' },
          { text: 'Troubleshooting', link: '/troubleshooting' },
        ],
      },
    ],

    socialLinks: [
      { icon: 'github', link: repository },
    ],

    editLink: {
      pattern: `${repository}/edit/master/docs/:path`,
    },

    footer: {
      message: 'Released under the MIT License.',
      copyright: 'by <a href="https://odiseo.io/en?utm_source=docs&utm_medium=footer&utm_campaign=sylius-theme-editor-plugin" target="_blank">Odiseo</a>',
    },
  },
})
