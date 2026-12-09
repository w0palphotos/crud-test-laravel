# Deployment and registry debugging

## Build stage failures

`ERROR: failed to solve: target stage "test" could not be found` and `target stage "production" could not be found` have the same cause: Dokploy's **Docker Build Stage** field takes a Dockerfile stage name, not an environment name.

Valid values come straight from `FROM ... AS <name>`:

```text
base
assets
dependencies
staging
runtime
```

Use `staging`, or leave the field empty to build the last stage `runtime`, which inherits `staging`. The branch being cloned must also contain those stages — compare `git ls-remote origin main` with local `HEAD` before touching UI settings. Unpushed code is the usual cause.

## HTTP symptoms

| Symptom | Cause | Check / fix |
| --- | --- | --- |
| `404 page not found` at `http://192.168.0.240:8088/login` | Traefik has no router for that Host | Open `https://crud.w0pal.my.id/login`, or `curl -H 'Host: crud.w0pal.my.id' ...` |
| `Bad Gateway` with correct Host | App task is down or restarting | `docker service ps testturnstyle-febe-wrepsl`, then `docker service logs --tail 40 ...` |
| `could not translate host name "turnstyledb"` | `DB_HOST` was the display name, not **Internal Host** | Set `DB_HOST=testturnstyle-db-spameu` and `DB_DATABASE=turnstyledb` |
| Login page loads but DB work fails | `DB_DATABASE` was `crud`; database is `turnstyledb` | Copy both values from the DB service General tab |
| Env correct in UI but old in service | Last deploy failed before applying env | Fix the deploy, then redeploy; verify with `docker service inspect` |

## Registry and rollbacks

Two rollback modes exist:

| Mode | Needs registry | When |
| --- | --- | --- |
| Local | No | Single Dokploy host — sufficient here |
| Registry-based | Yes | Separate build server, multiple hosts, offsite retention |

Working registry config:

```text
Registry Name:  crud-ghcr
Username:       w0palphotos
Password:       <classic PAT with write:packages>
Image Prefix:   w0palphotos
Registry URL:   ghcr.io
Server:         unset
```

Dokploy tags pushed images as `<registryUrl>/<imagePrefix||username>/<app-name>`, here `ghcr.io/w0palphotos/testturnstyle-febe-wrepsl:v1`. A full `ghcr.io/owner/repo` prefix produces an invalid nested tag.

| Error | Meaning | Fix |
| --- | --- | --- |
| `Get "https://ghcr.io/v2/": denied: denied` at login | Wrong token type or scopes | Classic PAT, not fine-grained; `write:packages` |
| `Login Succeeded`, layers pushed, then `error from registry: denied` | Read-only token | Add `write:packages`, update Password, Test Registry |
| `denied` from `registry.example.com` | Docs placeholder left in the URL | Use `ghcr.io` |

If a bad registry config makes every deploy fail, disable registry-based rollback in **Deployments → Rollback Settings**, deploy successfully, fix the PAT, then re-enable. Creating the registry alone does not enable registry rollback.

Rollback restores the deployment's env snapshot. After a rollback test, re-apply `APP_KEY`, `APP_URL`, `DB_*`, and Turnstile keys, then redeploy.

## Logs

Runtime logs are not build logs.

- Full deployment/build/push log on this host: `~/containers/dokploy/logs/<service>/<service>-<timestamp>.log`
- Latest one safely — `ls -t` is wrapped in this shell:

```sh
f=$(find ~/containers/dokploy/logs/testturnstyle-febe-wrepsl \
      -name '*.log' -printf '%T@ %p\n' | sort -rn | head -1 | cut -d' ' -f2-)
tail -f "$f"
```

- Runtime only: `docker service logs --tail 40 testturnstyle-febe-wrepsl`
- Running env: `docker service inspect testturnstyle-febe-wrepsl --format '{{range .Spec.TaskTemplate.ContainerSpec.Env}}{{println .}}{{end}}'`
