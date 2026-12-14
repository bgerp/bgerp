'use strict';

const fs = require('fs');
const ppf = require('../../fileman/js/ppfPreview.js');

async function write(bytes) {
    await new Promise((resolve, reject) => {
        process.stdout.write(bytes, err => err ? reject(err) : resolve());
    });
}

async function main() {
    const [mode, input, output] = process.argv.slice(2);
    const job = mode === 'inks' ? null : JSON.parse(fs.readFileSync(input, 'utf8'));
    const path = job ? job.paths[0] : input;
    if (fs.statSync(path).size > 48 * 1024 * 1024) throw Error('PPF exceeds 48 MiB.');
    const groups = ppf.parse(fs.readFileSync(path));
    if (!groups.length) throw Error('PPF has no embedded preview.');
    if (mode === 'inks') {
        const inks = new Set(groups.flatMap(g => g.plates.map(p => p.name))
            .filter(name => /^(?:PANTONE|PMS)\s+[\w -]{1,60}$/i.test(name)));
        fs.writeFileSync(output, JSON.stringify([...inks]));
        return;
    }

    // Stream one raster at a time. Neither the source nor intermediate plates enter the tile cache.
    for (const [group, sheet] of groups.entries()) {
        const views = ppf.views(sheet, {composite: '', plate: 'Plate'}, job.palette || {});
        for (const view of views) {
            if (view.plates.some(p => !p.data)) continue;
            const {width, height, data} = ppf.raster(view, job.previewOnly ? 900 : Infinity);
            await write(JSON.stringify({group, sheet: sheet.sheet, side: sheet.side, name: view.label,
                platesOnly: sheet.plates.length > 1 && !views[0].composite,
                omitted: view.omitted || [], width, height}) + '\n');
            await write(Buffer.from(data.buffer));
            if (job.previewOnly) return;
        }
    }
}

main().catch(err => { process.stderr.write(err.message + '\n'); process.exitCode = 1; });
