import { DatabaseSync } from 'node:sqlite';
import path from 'node:path';

export function openDatabase(dbFile = process.env.DB_FILE || path.resolve('data/buildtrack.sqlite')) {
  const db = new DatabaseSync(dbFile, { allowExtension: false });
  db.exec('PRAGMA foreign_keys = ON; PRAGMA busy_timeout = 5000;');
  return db;
}
