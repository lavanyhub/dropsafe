// Puts today's post ideas into the team's Notion content calendar. Safe to run again: an idea is added once.
//   php bin/console content | node --env-file=.env scripts/content_calendar.mjs
// The Notion table needs: Name (title), Key (text), Channel (select), Format (text), Facts (text), Link (url), Status (select).
const { NOTION_TOKEN: token, NOTION_DATA_SOURCE_ID: source, NOTION_API_URL: api = 'https://api.notion.com/v1' } = process.env;
if (!token || !source) {
  console.log('Content calendar: no Notion keys, skipped.');
  process.exit(0);
}

const wait = (ms) => new Promise((resolve) => { setTimeout(resolve, ms); });

const notion = async (path, body, tries = 4) => {
  const reply = await fetch(`${api}${path}`, {
    method: 'POST',
    headers: { Authorization: `Bearer ${token}`, 'Notion-Version': '2025-09-03', 'Content-Type': 'application/json' },
    body: JSON.stringify(body),
    signal: AbortSignal.timeout(15000),
  });
  if (reply.status === 429 && tries > 1) { // Notion says how long to wait
    await wait(1000 * Number(reply.headers.get('retry-after') ?? 1));
    return notion(path, body, tries - 1);
  }
  if (!reply.ok) throw new Error(`Notion answered ${reply.status} for ${path}`);
  return reply.json();
};

const text = (value) => ({ rich_text: [{ text: { content: value.slice(0, 1900) } }] });

let input = '';
for await (const chunk of process.stdin) input += chunk;

let added = 0;
const ideas = JSON.parse(input);
for (const idea of ideas) {
  const { results } = await notion(`/data_sources/${source}/query`, {
    filter: { property: 'Key', rich_text: { equals: idea.key } }, page_size: 1,
  });
  if (results.length > 0) continue;
  await notion('/pages', {
    parent: { type: 'data_source_id', data_source_id: source },
    properties: {
      Name: { title: [{ text: { content: idea.title } }] },
      Key: text(idea.key),
      Channel: { select: { name: idea.channel } },
      Format: text(idea.format),
      Facts: text(idea.facts),
      Link: { url: idea.link },
      Status: { select: { name: 'Idea' } },
    },
    children: [{ object: 'block', type: 'image', image: { type: 'external', external: { url: idea.image } } }],
  });
  added += 1;
}
console.log(`Content calendar: ${added} new ideas, ${ideas.length - added} already there.`);
