# Search Proxy Service

## Overview

The Search Proxy Service is a standalone Node.js microservice that handles search queries for the UniHelp search. It acts as an intermediary between the frontend and Elasticsearch, providing a scalable and dedicated backend for search functionality.

## Purpose

- **Search Query Handler**: Processes and executes search requests against Elasticsearch
- **Scalable Architecture**: Separate service that can be independently scaled based on search traffic.
- **API Gateway**: Provides a clean REST API interface for search and AI completion operations

## Technology Stack

- **Framework**: [Fastify](https://fastify.dev/) - Fast and low overhead web framework for Node.js

## API Endpoints

### Search
```
GET /api/search/:index?query=<search_term>
```
Performs a multi-match search across title and body fields with fuzzy matching.

**Parameters:**
- `index` (path): Elasticsearch index name
- `query` (query string): Search term

**Response:**
```json
{
  "results": [
    {
      "title": "Content title",
      "body": "Content body",
      "index": "content_index",
      "score": 1.234,
      "highlights": {
        "title": ["<em>search</em> term"],
        "body": ["Content with <em>search</em> highlighted"]
      }
    }
  ]
}
```

## Environment Configuration

### Local Development (DDEV)

The service runs in a Docker container managed by DDEV:

- **Port**: 3030 (mapped from container port 3030)
- **Elasticsearch**: `http://elasticsearch:9200`
- **Environment**: `NODE_ENV=development`
- **Auto-reload**: Uses nodemon for development with file watching

**DDEV Configuration** (`.ddev/docker-compose.node-server.yaml`):
```yaml
services:
  node-server:
    container_name: ddev-${DDEV_SITENAME}-node
    image: node:22
    environment:
      - NODE_ENV=development
      - PORT=3030
      - ES_NODE=http://elasticsearch:9200
    working_dir: /var/www/html/search-service
    command: ["npm", "run", "dev"]
    ports:
      - "3030:3030"
```

**Local Access**: `http://localhost:3030`

### Remote Environments (Silta)

The service is deployed as a separate microservice alongside the main Drupal application:

- **Port**: 3000
- **Elasticsearch**: Dynamic host based on Kubernetes service discovery
- **Environment**: `NODE_ENV=production`
- **Scaling**: Auto-scaling enabled (2-3 replicas)
- **Routing**: Exposed via `/api` route

**Production Configuration** (`silta/silta-node.yml`):
```yaml
services:
  node:
    exposedRoute: "/api"
    port: 3000
    env:
      NODE_ENV: production
      PORT: 3000
      ES_NODE: http://<ES_HOST>:9200
    autoscaling:
      enabled: true
      minReplicas: 2
      maxReplicas: 3
```

## Deployment

### CircleCI Pipeline

The service is built and deployed via CircleCI using the `silta/frontend-build-deploy` job:

1. **Build Phase**:
   - Installs npm dependencies in `search-service/` directory
   - Creates Docker image using `silta/node.Dockerfile`
   - Build context is set to `./search-service`

2. **Deploy Phase**:
   - Deploys to Kubernetes using Silta configuration
   - Configures environment variables including dynamic Elasticsearch host
   - Sets up auto-scaling and ingress rules

### Docker Configuration

**Dockerfile** (`silta/node.Dockerfile`):
```dockerfile
FROM wunderio/silta-node:22-alpine-v1.2.1

COPY . /app
WORKDIR /app

ENV PORT 3000
CMD ["node", "server.js"]
```

## Development

### Running Locally

1. **With DDEV** (Recommended):
   ```bash
   ddev start
   # Service automatically starts at https://unihelp.ddev.site/api/search
   ```

2. **Standalone**:
   ```bash
   cd search-service
   npm install
   npm run dev
   ```

### Available Scripts

- `npm start`: Start the production server
- `npm run dev`: Start development server with auto-reload (nodemon)
- `npm test`: Run tests (not implemented yet)
