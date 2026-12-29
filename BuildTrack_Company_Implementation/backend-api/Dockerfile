FROM node:24-alpine
WORKDIR /app
COPY package*.json ./
RUN npm ci --omit=dev
COPY src ./src
RUN mkdir -p /app/data
EXPOSE 3001
CMD ["sh", "-c", "node src/migrate.js && node src/seed.js && node src/server.js"]
