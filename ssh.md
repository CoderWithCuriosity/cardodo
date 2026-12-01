# SSH Guide for Cardodo

This guide explains how SSH is used to deploy this project to cPanel. It assumes you have a cPanel account with SSH access.

---

## 1. What SSH is

SSH (Secure Shell) is a secure way to log in to a server, run commands on it, and copy files to it. Everything it sends is encrypted.

To connect you need four things:

| Thing | Example | Where you find it |
| --- | --- | --- |
| Host | `your-host.example.com` | cPanel → SSH Access, or your host's welcome email |
| Port | `22` or a custom port | Same place. Shared hosts often don't use port 22. |
| Username | `your-cpanel-user` | cPanel home page, "Current User" |
| Key | your SSH key | cPanel → SSH Access |

The command shape is always:

```bash
ssh -p PORT USERNAME@HOST
```

---

## 2. Keys vs passwords

A **password** is something you type. A **key pair** is safer:

- A **private key** stays on your computer (or in a secret store). Never share it.
- A **public key** is safe to share. You put it on the server, and the server uses it to check that you hold the matching private key.

A **passphrase** is an optional password that locks the private key on your computer. You type it when you use the key.

Two kinds of key are used in this project:

| Key | Passphrase? | Where it lives | What it's for |
| --- | --- | --- | --- |
| Your personal key | Yes | Your computer | You logging in by hand |
| Deploy key | **No** | GitHub secret `SSH_KEY` | GitHub Actions deploying automatically |

GitHub Actions can't type a passphrase, which is why the deploy key has none. Keep it out of your personal use.

---

## 3. Log in by hand (optional)

If you want to look at the server yourself:

```bash
ssh -p PORT -i ~/.ssh/your_key USERNAME@HOST
```

- `-p` sets the port.
- `-i` chooses the key file.
- You'll be asked for the key's passphrase, not the account password.

Type `exit` to leave the server.

---

## 4. Create the deploy key (on the server)

The deploy key has no passphrase and is used only by GitHub Actions. Run these in the cPanel terminal (Advanced → Terminal):

```bash
mkdir -p ~/.ssh && chmod 700 ~/.ssh
ssh-keygen -t ed25519 -C "github-actions-cardodo" -f ~/.ssh/github_cardodo -N ""
cat ~/.ssh/github_cardodo.pub >> ~/.ssh/authorized_keys
chmod 600 ~/.ssh/authorized_keys
cat ~/.ssh/github_cardodo
rm ~/.ssh/github_cardodo
```

What each line does:

1. `mkdir -p ~/.ssh && chmod 700 ~/.ssh` creates the SSH folder, readable only by you.
2. `ssh-keygen ... -N ""` creates a new key pair. `-N ""` means no passphrase.
3. `cat ... .pub >> authorized_keys` adds the **public** key to the list of keys allowed to log in.
4. `chmod 600 authorized_keys` keeps that list private.
5. `cat ~/.ssh/github_cardodo` prints the **private** key. Copy the whole output, from `-----BEGIN` to `-----END`.
6. `rm ~/.ssh/github_cardodo` deletes the private copy from the server. Once it's in GitHub, you don't need it here.

**Never paste the private key into chat or into a file in the repo.**

---

## 5. Put the values into GitHub

Repository → **Settings** → **Secrets and variables** → **Actions** → **New repository secret**:

| Name | Value |
| --- | --- |
| `SSH_KEY` | The whole private key from step 4, including the `BEGIN` and `END` lines |
| `SSH_HOST` | Your host, from cPanel → SSH Access |
| `SSH_PORT` | Your SSH port, from cPanel → SSH Access |
| `SSH_USER` | Your cPanel username |
| `DEPLOY_PATH` | The full server folder where the site lives, e.g. `/home/your-cpanel-user/public_html/cardodo` |

Secrets can't be read back once saved. If you lose the key, make a new one.

---

## 6. How the deploy uses SSH

The workflow in `.github/workflows/deploy.yml` does this on every push to `main`:

1. Writes `SSH_KEY` to a file on the GitHub runner and sets it to read-only.
2. Asks the server for its fingerprint with `ssh-keyscan`, so it knows it's talking to the right server.
3. Packs the project into `release.tgz`. It skips `.git/`, `.github/`, the live data files (`data/*.json`), uploaded QR images (`uploads/qr_*`) and `serve.bat`.
4. Uploads the archive with `scp`, then connects again to unpack it in `DEPLOY_PATH`.

What this means on the server:

- **Live data is never overwritten.** `data/*.json` (admin password, SMTP password, buyers, payments) and uploaded QR images stay where they are.
- **Files you delete from the repo are not deleted on the server.** Remove them by hand in cPanel if you need to.
- **The server only needs SSH, `scp` and `tar`**, which cPanel accounts have.

Nothing in the repository contains the host, user, port or key. Those are only in GitHub secrets.

---

## 7. Test the connection

From your computer, with the deploy key in a temporary file, you can check the connection before a deploy:

```bash
ssh -p PORT -i /path/to/deploy_key USERNAME@HOST "echo connected"
```

If you see `connected`, the key works. Delete the temporary copy afterwards.

---

## 8. Common problems

| Message | Cause | Fix |
| --- | --- | --- |
| `Permission denied (publickey)` | The public key isn't in the server's `authorized_keys`, or the wrong private key is in `SSH_KEY` | Repeat step 4. Make sure `SSH_KEY` is the matching private key. |
| `Connection refused` or timeout | Wrong port, or the host is blocking you | Check `SSH_PORT` against cPanel → SSH Access |
| `Host key verification failed` | The server's fingerprint changed | Check the host is still the one you expect, then run the connection again to refresh it. |
| `Bad permissions` on the key | The key file is readable by others | `chmod 600` on the private key file |
| Passphrase prompt in GitHub Actions | You used a key that has a passphrase | Use the deploy key from step 4, which has none |
| `REMOTE HOST IDENTIFICATION HAS CHANGED` | Same as the fingerprint row above | Only remove the old entry from `~/.ssh/known_hosts` after you've confirmed the server change is legitimate |
| Deploy succeeds but the site is old | The unpack didn't overwrite the files you changed | Check `DEPLOY_PATH` is the folder the website serves |

---

## 9. Safety rules

- Keep private keys off Git, off chat, and off shared drives.
- Use the separate deploy key for this project only, with no personal access.
- Remove keys you no longer use: delete their lines from `~/.ssh/authorized_keys` on the server.
- If a key leaks, remove its public key from `authorized_keys` and create a new one.
- Rotate any password that has appeared in a chat or a commit.
