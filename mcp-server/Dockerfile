FROM node:24-slim

WORKDIR /mcp-server
COPY package.json package-lock.json ./
RUN npm ci
COPY . .
USER node
CMD ["node", "src/index.ts"]
