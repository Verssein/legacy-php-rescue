FROM node:24-slim@sha256:57701ab7c5e907b8a28c043c4ae5dad66156fc2016bc05602f07d688cf2c0202

WORKDIR /mcp-server
COPY package.json package-lock.json ./
RUN npm ci
COPY . .
USER node
CMD ["node", "src/index.ts"]
