import { unlink } from 'node:fs/promises';
import { basename, dirname, resolve } from 'node:path';

export default async function removeDatabase() {
    const path = process.env.PBI06_TEST_DATABASE;
    if (process.env.PBI06_SQLITE_TESTS !== '1' || !path
        || path !== process.env.PBI06_GENERATED_DATABASE
        || dirname(path) !== resolve('storage/framework/testing')
        || !/^pbi06-e2e-[a-f0-9-]+\.sqlite$/.test(basename(path))) {
        return;
    }

    await unlink(path).catch(error => {
        if (error.code !== 'ENOENT') throw error;
    });
}
