# Creator

People make their own servers within the share you give them, without paying. Only what runs counts, if you like: somebody with 8 GB may keep five servers
and run those that fit.

Made by [Zrzur](https://zrzur.com), part of [Bloxent](https://github.com/bloxent): extensions and a new look for Pterodactyl v2.

![A person's own page: the share with what is left of it, and four servers as landscapes, two of them running](art/page.webp)

## What you get

- **New server.** A page beside the list of servers. Choose a game, set memory, processor and disk with sliders, give it a name, look once more, done. It is
  made, installed and started, and the page shows each step.
- **Built like a world.** The new server is a piece of land that grows while you choose: more memory makes it wider, more disk makes the ground deeper, more
  processor lifts the sun. What is left of the share is always in sight and moves along.
- **Only what runs counts.** Or strictly every server, you choose. A server that is off gives its memory and processor back. At a start that does not fit,
  the page says so in words, asks which running one may go off, waits until its world is saved and then starts the other.
- **Shares.** Memory, processor, disk, number of servers, databases, backups and ports; for everybody, for new accounts, for a role, for one person. The most
  specific one counts, and the page says which and why. A share can end, with a warning before. Nothing is deleted unless you switch that on.
- **Games.** Any egg, with a smallest and a largest size, fixed values and those people fill in, versions, as many extra ports as the game needs, nodes and
  schedules. Or copy a server you have set up, with or without its files.
- **Later.** Another size, or delete with the name typed. A disk never becomes smaller than the files on it.
- **For you.** Say yes to each wish by hand if you want, see who has what, and see for each node what is promised, what runs and what is really there, with
  an honest word when you promise too much.

In English, Arabic, German, French, Spanish, Russian and Chinese.

## Every feature in pictures

The people, servers and games in the pictures are made up, and so is what the machine in the overview has and uses.

### Choose a game

In the groups and the order you have set. What does not fit into the share says what is missing.

![Dialog with the games, each with its landscape, one sentence and its smallest size](art/games.webp)

### Watch it grow

Three sliders, and the land follows. The bars show what is left with this server in it.

![Dialog with a wide landscape, the share, and sliders for memory, processor and disk](art/size.webp)

### Make room for another one

There is no place for it? Then choose which running server may go off. It is stopped in the normal way and never forced.

![Dialog that asks which of the running servers may be stopped](art/swap.webp)

### Decide who gets how much

Everybody, new accounts, a role, or one person, each with an end if you like.

![The list of shares, the most specific first](art/shares.webp)

### Open your games

Drag them into groups. Each has its own sizes, values, ports, nodes and schedules.

![The games in their groups, with sizes and the number of servers](art/admin-games.webp)

### Say how much, and with which start values

![Card of a game with smallest, starting and largest size](art/game.webp)

### See what you have promised

For each node: promised, running now, and what is really there. Below stands what deserves a look.

![Overview with numbers, warnings and a node with its bars](art/overview.webp)

### See who has what

![List of people with their servers, memory and disk](art/people.webp)

### Say yes or no

Only if you want to be asked. The share is kept for the wish meanwhile.

![Two wishes that wait, with their size, and below them what became of the earlier ones](art/wishes.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The page in Arabic, laid out from right to left"> <img src="art/phone.webp" width="26%" alt="The page on a phone">

## Install

    blx install https://github.com/bloxent/creator

You need Pterodactyl v2 and [blx](https://github.com/bloxent/bloxent). Without blx: take the `.blx` file from the newest release, rename it to
`.pteroext` and upload it under Admin, Extensions. The queue worker and the scheduler of the panel have to run, as the panel itself needs them.

Then open Creator in the administration: add a game, add a share for everybody. That is all.

Seven languages: English, Arabic, German, French, Spanish, Russian, Chinese. The panel takes the word in its menu from the package, so
that one stays English unless the extension [Languages](https://github.com/bloxent/languages) is installed.

To take it away: `blx remove creator`. The servers stay, they are ordinary servers of the panel. Games, shares and copied files of Creator go.

## With our other extensions

Creator works alone. If one of these is there, it uses it:

| Extension | What it adds |
|---|---|
| Staff | a share can belong to a role |
| Templates | people can choose a finished template for the new server |
| Subdomains | people can choose an address for it |
| Eggs | "Another game" leads to its page for switching games |
| Splitter | the parts of a server count together, and its size is left to Splitter |
| Plans | you choose for which servers the size page is there |
| Zrzur Bot | messages arrive in Zrzur; without it by e-mail |
| Roost | the landscapes have the colours of the worlds in the panel |

## How "only what runs counts" is kept

Before every start the node (Wings) asks the panel for the settings of the server. Creator answers there, one question after the other. So two starts at the
same moment never both get the last room, and it does not matter how a server is started: the button, the console, an API key, a schedule, another
extension, the restart after a crash, or the node coming back after the machine was restarted.

What cannot be prevented, only noticed and put right:

- **A container somebody starts by hand** on the machine, past the node. The scheduler looks once a minute and stops it in the normal way.
- **A start in the very seconds in which the settings of the same server are saved.** The node asks the same question for both, and Creator cannot tell them
  apart. It looks again after six seconds.
- **A server that kept running while the node was updated or restarted.** The node takes it over without asking. It had its place already.
- **A share that became smaller while the machine was off.** When it comes back, the servers of that person may all stay off, not only the ones that no longer
  fit. A minute later each can be started again.
- **A fault in Creator itself** never keeps a server off. The look of every minute comes behind it.

If a node does not answer, its servers keep their place: what nobody knows is counted as running.

You can promise more memory than a node has. That works as long as not everybody plays at once. When it does not, the last start is refused with "the machine is
full", and the overview tells you before how far you have gone.

## What is safe about it

- The number that counts is always read from the servers themselves. Whoever changed one, and by which way, it counts with what it has now.
- One wish after the other for each person, also from two windows and with one press sent twice.
- People never choose a node, an egg, a start command or a port. An image or a value they can only choose if you opened it, and what you have fixed they cannot
  change later on the page of the server either.
- Only the owner of a server changes its size or deletes it here, never a helper, and never an API key.
- If making a server breaks off, it is taken away again and the share is free at once. If the node is away just then, the rest cannot start and is taken away
  as soon as the node answers.
- When a server is copied, passwords and keys in its start values are left out. Files you take along are copied as they are, also with passwords in them.
- After a share has ended something is deleted only if you switched it on, only what no longer fits, and only when a warning went out at least three days before.

## Limits

- The line "Bloxent by Zrzur" has to stay. Where it is removed, the extension stops until it is back; the panel goes on. While it is stopped, starts are not
  held either.
- What can only be noticed afterwards stands above under "How only what runs counts is kept".

## Outside calls

None. No tracking.

## What was not tried

- Hundreds of people at the same time. Tried were up to seven orders of one person and three starts at the same moment.
- Two or more nodes on different machines. Tried was one real node.
- Real games: a small pretended game server took their place, with the real node, installation, start, stop and crash.
- A real address through Subdomains: that needs an account at a DNS provider. The list of domains and the refusals were tried.
- Side by side with Eggs, Plans and Zrzur Bot. Staff, Splitter and Templates were tried for real.
- Real e-mails and Zrzur messages. The texts were checked, nothing was sent.
