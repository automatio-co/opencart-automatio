# Automatio for OpenCart

Ask an AI agent to look something up on the web, write a draft for your blog, or check a text, inside the admin of your shop.

![A question and its answer in the admin](docs/answer.png)

## What it does

The page "Ask Automatio" in the menu of the admin has four buttons:

- **Research a question.** For example: `Which certificates does an electric kettle need to be sold in the EU?` The agent opens real web pages and answers with its sources, so an answer takes from half a minute to a few minutes. You can leave the page and come back.
- **Write a draft.** Say what the article is about and for whom. "Save as draft" makes a blog article that is switched off, so nothing is published until you switch it on.
- **Check a text.** Paste a product text. The agent compares each statement with public sources.
- **Read a page.** Paste an address and get its text.

![The draft in OpenCart](docs/article.png)

## Install

You need OpenCart 4.1 and PHP 8.0 or newer.

1. Get `automatio.ocmod.zip` from the [latest release](https://github.com/automatio-co/opencart-automatio/releases) and keep its name.
2. Open Extensions > Installer, upload the file and press the green button beside it.
3. Open Extensions > Extensions, choose "Modules" and press the green button beside "Automatio", then the blue one.
4. Make an account at https://automatio.ai (free to start with 1,000 credits, no card) and [make an API key](https://automatio.ai/integrations?tab=api-keys). Tick "Agent runs", limit the key to "Web & SEO" and "Browser", and set a spend budget.
5. Paste the key, switch the status on and save. OpenCart checks the key before it saves it.

## What is sent

Only the text you write in the box. Nothing of your shop, orders or customers is sent. It goes to Automatio, an outside service ([privacy](https://automatio.ai/privacy)). The key is stored with the settings of your shop, and it is never sent to the browser.

Each question uses credits of the Automatio account the key belongs to. The page shows how many.

Only an admin user who may modify the extension can ask.

## Tests

[CI](.github/workflows/ci.yml) installs the zip in a real OpenCart and works it in a real browser.

The folder `system/library/automatio` holds [automatio-php](https://github.com/automatio-co/automatio-php), the PHP client.

Help: support@automatio.ai or an [issue](https://github.com/automatio-co/opencart-automatio/issues). Licence: MIT.
