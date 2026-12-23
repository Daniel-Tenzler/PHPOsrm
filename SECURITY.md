# Security policy

Report vulnerabilities privately through **Security → Report a vulnerability** on the project's GitHub repository. If private reporting is unavailable, ask the maintainer to enable it without disclosing details in a public issue. Include the affected SDK, PHP and OSRM versions, impact and a minimal synthetic example. Remove credentials, customer locations and real traces.

Security fixes target the latest stable minor as described in the [support policy](docs/compatibility.md). Use trusted transports and endpoints, HTTPS for remote credentials and separate cache scopes for distinct grants. Treat cached bodies and exception chains as sensitive. See [cache isolation](docs/configuration.md#optional-psr-16-caching).
