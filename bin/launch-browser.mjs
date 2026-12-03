// Starts the headless shell the browser suite drives and opens a blank page. CI runs it after
// `playwright install`, so a runner image that lacks a library the shell links against fails here
// with the loader's own message, not as a hang inside a test.
import { chromium } from 'playwright';

try {
    const browser = await chromium.launch();

    await (await browser.newPage()).goto('about:blank');
    await browser.close();
} catch (error) {
    console.error(error instanceof Error ? error.message : error);
    process.exit(1);
}
