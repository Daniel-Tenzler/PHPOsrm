# Troubleshooting

| Symptom | First check |
|---|---|
| `TransportException` | Confirm the server is reachable from the PHP process. Inside Docker, `localhost` means the PHP container itself. Check timeouts on the injected transport. |
| 401/403 | Confirm the proxy's expected header. `apiKey` sends `X-API-Key`, not a bearer token. |
| `InvalidUrl` or HTML instead of JSON | Supply just the base URL and proxy prefix. Use `request()` to inspect status and content type locally. |
| `NoSegment` or unexpected continent | Verify longitude/latitude order, map coverage, profile, radiuses and bearings. |
| `NoRoute` or `null` table cells | Check connectivity and exclusions. A zero in a binary matrix can mean unreachable; compare JSON. |
| `TooBig` or HTTP 414 | Check the backend's point limit and proxy URL limit. Reduce the input; splitting a trip changes the optimization problem. |
| Missing binary runtime | Install `google/flatbuffers` as described in [configuration](configuration.md#optional-flatbuffers) or use JSON. |
| Stale answers after map updates | Replace `datasetRevision` when deploying the new graph and discard old hints. TTL changes do not evict existing entries. |
| Cache never hits | Check the adapter, TTL, scope for authenticated calls and whether you used raw `request()`. |

See [exception handling](responses.md#catching-failures). Report the SDK/PHP/backend versions, service, format and a synthetic reproduction. Keep real coordinates, tokens, hints, URLs, response bodies and exception traces private.
